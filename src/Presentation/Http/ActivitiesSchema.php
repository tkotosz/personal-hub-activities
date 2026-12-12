<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\ActivityTotals\ActivityTotals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\GetTrack\Error\NoTrack;
use App\Application\GetTrack\GetTrack;
use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\SyncRequested;
use App\Application\ListActivities\ListActivities;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\RenameActivity\Data\RenameCommand;
use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\RenameActivity\RenameActivity;
use App\Application\SetGarminKey\SetGarminKey;
use App\Domain\Activity;
use App\Domain\ActivityId;
use App\Domain\GarminKey;
use App\Domain\InvalidValue;
use App\Domain\PendingPush;
use App\Domain\SyncStatus;
use App\Domain\TitlePushes;
use App\Domain\TrackPoint;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use PersonalHub\Sdk\GraphQL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Tkotosz\GraphQLFederation\Subgraph;

/**
 * The admin subgraph: schema/admin.graphql and its resolvers. Each resolver reads its arguments
 * into a use case's command and turns the result into the schema's shape (payloads with
 * `userErrors`, as the platform's conventions say). Long work (a sync, an import) is handed to
 * the worker through the `jobs` queue.
 */
final readonly class ActivitiesSchema
{
    public function __construct(
        private ListActivities $list,
        private ActivityTotals $totals,
        private GetTrack $track,
        private RenameActivity $rename,
        private SetGarminKey $setGarminKey,
        private TitlePushes $pushes,
        private GarminKey $garminKey,
        private SyncStatus $syncStatus,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private string $schemaDir,
    ) {
    }

    public function admin(): Subgraph
    {
        $sdl = (string) file_get_contents($this->schemaDir . '/admin.graphql');

        return new Subgraph($sdl, [
            'Query.activities' => fn (mixed $root, array $args): array => $this->activities($args),
            'Query.activity' => fn (mixed $root, array $args): ?array => self::activityOrNull(
                $this->list->one(self::string($args, 'id')),
            ),
            'Query.activityTotals' => fn (mixed $root, array $args): array => array_map(
                static fn (TotalsRow $row): array => (array) $row,
                $this->totals->run(self::filter($args), TotalsGroup::from(strtolower(self::string($args, 'groupBy')))),
            ),
            'Query.garminConnection' => fn (): array => $this->garminConnection(),
            'Activity.track' => fn (array $activity, array $args): ?array => $this->trackOf($activity, $args),
            'Activity.pendingTitlePushes' => fn (array $activity): array => $this->pendingOf($activity),
            'Mutation.renameActivity' => fn (mixed $root, array $args): array => $this->renameActivity($args),
            'Mutation.syncActivities' => fn (): array => $this->start(new SyncRequested()),
            'Mutation.importStravaExport' => fn (mixed $root, array $args): array => $this->start(
                new ImportRequested(self::string($args, 'path')),
            ),
            'Mutation.setGarminKey' => fn (mixed $root, array $args): array => $this->setGarminKey($args),
        ], [
            'Activity' => fn (array $key): ?array => self::activityOrNull($this->list->one((string) ($key['id'] ?? ''))),
        ], $this->logger);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function activities(array $args): array
    {
        $first = is_int($args['first'] ?? null) ? $args['first'] : null;
        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->list->page(self::filter($args), $first, $after);
        $nodes = array_map(self::activity(...), $page->nodes);
        $last = $page->nodes === [] ? null : $page->nodes[array_key_last($page->nodes)]->id;

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last),
            ],
            'totalCount' => $page->totalCount,
        ];
    }

    /**
     * @param array<string, mixed> $activity
     * @param array<string, mixed> $args
     * @return ?array{points: list<array<string, mixed>>}
     */
    private function trackOf(array $activity, array $args): ?array
    {
        $track = $this->track->run((string) ($activity['id'] ?? ''), is_int($args['maxPoints'] ?? null) ? $args['maxPoints'] : 2000);
        if ($track instanceof NoTrack) {
            return null;
        }

        return ['points' => array_map(static fn (TrackPoint $p): array => [
            'time' => self::time($p->time),
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'elevationMeters' => $p->elevationMeters,
            'heartRate' => $p->heartRate,
            'power' => $p->power,
            'cadence' => $p->cadence,
        ], $track->points)];
    }

    /**
     * @param array<string, mixed> $activity
     * @return list<array<string, mixed>>
     */
    private function pendingOf(array $activity): array
    {
        $id = ActivityId::from((string) ($activity['id'] ?? ''));

        return $id instanceof InvalidValue ? [] : array_map(static fn (PendingPush $p): array => [
            'target' => $p->target,
            'attempts' => $p->attempts,
            'nextAttemptAt' => $p->nextAttemptAt === null ? null : self::time($p->nextAttemptAt),
            'lastError' => $p->lastError,
        ], $this->pushes->pendingFor($id));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function renameActivity(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $result = $this->rename->run(new RenameCommand(
            self::string($input, 'id'),
            self::string($input, 'name'),
            is_string($input['description'] ?? null) ? $input['description'] : null,
        ));

        return match (true) {
            $result instanceof Activity => [
                'activity' => self::activityOrNull($this->list->one($result->id->asString())),
                'userErrors' => [],
            ],
            $result instanceof ActivityNotFound => [
                'activity' => null,
                'userErrors' => [['path' => ['input', 'id'], 'code' => 'NOT_FOUND', 'message' => 'No activity with this id.']],
            ],
            default => [
                'activity' => null,
                'userErrors' => array_map(static fn (InvalidValue $e): array => [
                    'path' => ['input', $e->field],
                    'code' => $e->code,
                    'message' => $e->message,
                ], $result),
            ],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function setGarminKey(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];
        $expiresAt = is_string($input['expiresAt'] ?? null) ? self::parseTime($input['expiresAt']) : null;
        if (is_string($input['expiresAt'] ?? null) && $expiresAt === null) {
            return ['garminConnection' => null, 'userErrors' => [
                ['path' => ['input', 'expiresAt'], 'code' => 'INVALID_TIME', 'message' => 'Not a time (ISO 8601).'],
            ]];
        }
        $error = $this->setGarminKey->run(self::string($input, 'key'), $expiresAt);

        return $error === null
            ? ['garminConnection' => $this->garminConnection(), 'userErrors' => []]
            : ['garminConnection' => null, 'userErrors' => [
                ['path' => ['input', $error->field], 'code' => $error->code, 'message' => $error->message],
            ]];
    }

    /** @return array<string, mixed> */
    private function start(object $job): array
    {
        $this->bus->dispatch($job);

        return ['started' => true, 'userErrors' => []];
    }

    /** @return array<string, mixed> */
    private function garminConnection(): array
    {
        $last = $this->syncStatus->last();
        $expires = $this->garminKey->expiresAt();

        return [
            'keySet' => $this->garminKey->current() !== null,
            'keyExpiresAt' => $expires === null ? null : self::time($expires),
            'lastSyncAt' => $last === null ? null : self::time($last['at']),
            'lastSyncAdded' => $last['added'] ?? null,
            'lastSyncRenamed' => $last['updated'] ?? null,
            'lastSyncError' => $last['error'] ?? null,
        ];
    }

    /** @return ?array<string, mixed> */
    private static function activityOrNull(?ActivityView $view): ?array
    {
        return $view === null ? null : self::activity($view);
    }

    /** @return array<string, mixed> */
    private static function activity(ActivityView $v): array
    {
        return [
            'id' => $v->id,
            'source' => strtoupper(str_replace('-', '_', $v->source)),
            'garminId' => $v->garminId,
            'sport' => $v->sport,
            'startedAt' => self::time($v->startedAt),
            'durationSeconds' => $v->durationSeconds,
            'distanceMeters' => $v->distanceMeters,
            'elevationGainMeters' => $v->elevationGainMeters,
            'name' => $v->name,
            'description' => $v->description,
            'filePath' => $v->filePath,
        ];
    }

    /** @param array<string, mixed> $args */
    private static function filter(array $args): ActivityFilter
    {
        return new ActivityFilter(
            is_string($args['from'] ?? null) ? self::parseTime($args['from']) : null,
            is_string($args['to'] ?? null) ? self::parseTime($args['to']) : null,
            is_string($args['sport'] ?? null) ? $args['sport'] : null,
        );
    }

    /** @param array<string, mixed> $args */
    private static function string(array $args, string $name): string
    {
        return is_string($args[$name] ?? null) ? $args[$name] : '';
    }

    private static function parseTime(string $value): ?DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->format(DateTimeInterface::RFC3339_EXTENDED);
    }
}
