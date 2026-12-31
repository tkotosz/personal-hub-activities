<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\ActivityOverview\ActivityOverview;
use App\Application\ActivityOverview\ReadModel\OverviewRow;
use App\Application\ActivityTotals\ActivityTotals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\ActivityTotals\ReadModel\TotalsRow;
use App\Application\GetTrack\Error\NoTrack;
use App\Application\GetTrack\GetTrack;
use App\Application\Jobs\GarminImportRequested;
use App\Application\Jobs\ImportRequested;
use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\SyncRequested;
use App\Application\KeepActivityOffSite\KeepActivityOffSite;
use App\Application\ListActivities\ListActivities;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListSummits\ListSummits;
use App\Application\ListSummits\ReadModel\PeakCountryView;
use App\Application\ListSummits\ReadModel\PeakView;
use App\Application\ListSummits\ReadModel\SummitView;
use App\Application\ListSummits\ReadModel\SummitVisitView;
use App\Application\ListTowns\ListTowns;
use App\Application\ListTowns\ReadModel\TownCountryView;
use App\Application\ListTowns\ReadModel\TownVisitView;
use App\Application\RenameActivity\Data\RenameCommand;
use App\Application\RenameActivity\Error\ActivityNotFound;
use App\Application\RenameActivity\RenameActivity;
use App\Application\ResendName\ResendName;
use App\Application\ShowSiteRoutes\ShowSiteRoutes;
use App\Application\TitleTargetAccounts;
use App\Domain\Activity;
use App\Domain\ActivityEnds;
use App\Domain\ActivityId;
use App\Domain\ActivityWeathers;
use App\Domain\FileReferences;
use App\Domain\GarminKey;
use App\Domain\InvalidValue;
use App\Domain\PendingPush;
use App\Domain\Position;
use App\Domain\SiteRoutes;
use App\Domain\SyncStatus;
use App\Domain\TitlePushes;
use App\Domain\TitleTargetAccount;
use App\Domain\TrackEnds;
use App\Domain\TrackPoint;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use GraphQL\Type\Definition\ResolveInfo;
use PersonalHub\Sdk\GraphQL\Connection;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Messenger\MessageBusInterface;
use Tkotosz\GraphQLFederation\Subgraph;

use function Safe\file_get_contents;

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
        private ActivityOverview $overview,
        private ActivityTotals $totals,
        private GetTrack $track,
        private ListSummits $summits,
        private ListTowns $towns,
        private ActivityWeathers $weathers,
        private ActivityEnds $ends,
        private RenameActivity $rename,
        private ResendName $resend,
        private KeepActivityOffSite $keepOffSite,
        private ShowSiteRoutes $showSiteRoutes,
        private SiteRoutes $siteRoutes,
        private TitlePushes $pushes,
        private GarminKey $garminKey,
        private SyncStatus $syncStatus,
        private TitleTargetAccounts $accounts,
        private FileReferences $fileReferences,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private string $schemaDir,
    ) {
    }

    public function admin(): Subgraph
    {
        return new Subgraph(file_get_contents($this->schemaDir . '/admin.graphql'), [
            'Query.activities' => $this->activities(...),
            'Query.activity' => $this->activity(...),
            'Query.activityOverview' => $this->activityOverview(...),
            'Query.activityTotals' => $this->activityTotals(...),
            'Query.garminStatus' => $this->garminStatus(...),
            'Query.siteRoutes' => $this->siteRoutes(...),
            'Query.titleTargets' => fn (): array => array_map(self::target(...), $this->accounts->all()),
            'Activity.file' => $this->fileOf(...),
            'Activity.track' => $this->trackOf(...),
            'Activity.pendingTitlePushes' => $this->pendingOf(...),
            'Query.summits' => fn (): array => array_map(self::summit(...), $this->summits->all()),
            'Query.peaks' => $this->peaks(...),
            'Query.summitsStatus' => $this->summitsStatus(...),
            'Activity.summits' => $this->summitsOf(...),
            'Query.townsStatus' => $this->townsStatus(...),
            'Activity.towns' => $this->townsOf(...),
            'Activity.weather' => $this->weatherOf(...),
            'Activity.ends' => $this->endsOf(...),
            'Activity.route' => $this->routeOf(...),
            'Summit.visits' => $this->visitsTo(...),
            'Mutation.renameActivity' => $this->renameActivity(...),
            'Mutation.resendActivityName' => $this->resendActivityName(...),
            'Mutation.showSiteRoutes' => $this->showSiteRoutes(...),
            'Mutation.keepActivityOffSite' => $this->keepActivityOffSite(...),
            'Mutation.syncActivities' => fn (): array => $this->start(new SyncRequested()),
            'Mutation.importStravaExport' => $this->importStravaExport(...),
            'Mutation.importGarminExport' => $this->importGarminExport(...),
        ], [
            'Activity' => $this->reference(...),
        ], $this->logger);
    }

    /**
     * @param array<string, mixed> $args
     * @return ?array<string, mixed>
     */
    private function activity(mixed $root, array $args): ?array
    {
        return self::activityOrNull($this->list->one(self::string($args, 'id')));
    }

    /**
     * @param array<string, mixed> $key
     * @return ?array<string, mixed>
     */
    private function reference(array $key): ?array
    {
        return self::activityOrNull($this->list->one(self::string($key, 'id')));
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function activityOverview(mixed $root, array $args, mixed $context, ResolveInfo $info): array
    {
        return array_map(static fn (OverviewRow $row): array => [
            'id' => $row->id,
            'name' => $row->name,
            'sport' => $row->sport,
            'startedAt' => self::time($row->startedAt),
            'endedAt' => $row->endedAt === null ? null : self::time($row->endedAt),
            'durationSeconds' => $row->durationSeconds,
            'distanceMeters' => $row->distanceMeters,
            'elevationGainMeters' => $row->elevationGainMeters,
            'ends' => self::ends($row->ends),
            'route' => $row->route,
            'isOffSite' => $row->isOffSite,
        ], $this->overview->run(withRoutes: array_key_exists('route', $info->getFieldSelection())));
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function activityTotals(mixed $root, array $args): array
    {
        $group = TotalsGroup::tryFrom(strtolower(self::string($args, 'groupBy'))) ?? TotalsGroup::All;

        return array_map(static fn (TotalsRow $row): array => [
            'key' => $row->key,
            'count' => $row->count,
            'distanceMeters' => $row->distanceMeters,
            'durationSeconds' => $row->durationSeconds,
            'elevationGainMeters' => $row->elevationGainMeters,
        ], $this->totals->run(self::filter($args), $group));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function importStravaExport(mixed $root, array $args): array
    {
        return $this->start(new ImportRequested(self::string($args, 'path')));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function importGarminExport(mixed $root, array $args): array
    {
        return $this->start(new GarminImportRequested(self::string($args, 'path')));
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function activities(mixed $root, array $args): array
    {
        $first = is_int($args['first'] ?? null) ? $args['first'] : null;
        $after = Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->list->page(self::filter($args), $first, $after);
        $nodes = array_map(self::shape(...), $page->nodes);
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
     * @param array<string, mixed> $args
     * @return ?array{points: list<array<string, mixed>>}
     */
    private function trackOf(mixed $activity, array $args): ?array
    {
        $id = is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '';
        $track = $this->track->run($id, is_int($args['maxPoints'] ?? null) ? $args['maxPoints'] : 2000);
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

    /** @return list<array<string, mixed>> */
    private function summitsOf(mixed $activity): array
    {
        $id = is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '';

        return array_map(self::visit(...), $this->summits->ofActivity($id));
    }

    /** @return list<array<string, mixed>> */
    private function townsOf(mixed $activity): array
    {
        $id = is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '';

        return array_map(self::townVisit(...), $this->towns->ofActivity($id));
    }

    /** @return array<string, mixed> */
    private function townsStatus(): array
    {
        return ['countries' => array_map(static fn (TownCountryView $c): array => [
            'country' => $c->country,
            'towns' => $c->towns,
            'refreshedAt' => self::time($c->refreshedAt),
        ], $this->towns->countries())];
    }

    /** @return array<string, mixed> */
    private static function townVisit(TownVisitView $v): array
    {
        return [
            'town' => ['id' => $v->townId, 'name' => $v->name, 'country' => $v->country],
            'enteredAt' => self::time($v->at),
            'isFirst' => $v->isFirst,
        ];
    }

    /** @return ?array<string, mixed> */
    private function weatherOf(mixed $activity): ?array
    {
        $id = ActivityId::from(is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '');
        $weather = $id instanceof InvalidValue ? null : $this->weathers->of($id);

        return $weather === null ? null : [
            'temperatureCelsius' => $weather->temperature,
            'lowestCelsius' => $weather->lowest,
            'highestCelsius' => $weather->highest,
            'feelsLikeCelsius' => $weather->feelsLike,
            'sky' => $weather->sky->value,
            'daylight' => $weather->daylight,
            'wind' => [
                'metersPerSecond' => $weather->wind,
                'gustsMetersPerSecond' => $weather->gusts,
                'directionDegrees' => $weather->windDirection,
            ],
        ];
    }

    /** @return ?array<string, array{latitude: float, longitude: float}> */
    private function endsOf(mixed $activity): ?array
    {
        $id = ActivityId::from(is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '');

        return self::ends($id instanceof InvalidValue ? null : $this->ends->of($id));
    }

    /** @return ?list<string> */
    private function routeOf(mixed $activity): ?array
    {
        $id = ActivityId::from(is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '');

        return $id instanceof InvalidValue ? null : $this->overview->routeOf($id);
    }

    /** @return ?array<string, array{latitude: float, longitude: float}> */
    private static function ends(?TrackEnds $ends): ?array
    {
        $place = static fn (Position $p): array => ['latitude' => $p->latitude, 'longitude' => $p->longitude];

        return $ends === null ? null : ['start' => $place($ends->start), 'end' => $place($ends->end)];
    }

    /** @return list<array<string, mixed>> */
    private function visitsTo(mixed $summit): array
    {
        $id = is_array($summit) && is_string($summit['id'] ?? null) ? $summit['id'] : '';

        return array_map(fn (SummitVisitView $v): array => [
            ...self::visit($v),
            'activity' => self::activityOrNull($this->list->one($v->activityId)),
        ], $this->summits->toSummit($id));
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    private function peaks(mixed $root, array $args): array
    {
        return array_map(static fn (PeakView $v): array => [
            'id' => $v->peak->id,
            'name' => $v->peak->name,
            'elevationMeters' => $v->peak->elevationMeters,
            'latitude' => $v->peak->position->latitude,
            'longitude' => $v->peak->position->longitude,
            'isReached' => $v->isReached,
        ], $this->summits->peaksOf(self::string($args, 'country')));
    }

    /** @return array<string, mixed> */
    private function summitsStatus(): array
    {
        return [
            'countries' => array_map(static fn (PeakCountryView $c): array => [
                'country' => $c->country,
                'peaks' => $c->peaks,
                'refreshedAt' => self::time($c->refreshedAt),
            ], $this->summits->countries()),
            'activitiesWithoutPeaksAround' => array_values(array_filter(array_map(
                fn (string $id): ?array => self::activityOrNull($this->list->one($id)),
                $this->summits->withoutPeaksAround(),
            ), static fn (?array $activity): bool => $activity !== null)),
        ];
    }

    /** @return array<string, mixed> */
    private static function visit(SummitVisitView $v): array
    {
        return [
            'summit' => self::summit($v->summit),
            'reachedAt' => self::time($v->reachedAt),
            'distanceMeters' => $v->distanceMeters,
            'isFirst' => $v->reachedAt->getTimestamp() === $v->summit->firstVisitAt->getTimestamp(),
        ];
    }

    /** @return array<string, mixed> */
    private static function summit(SummitView $s): array
    {
        return [
            'id' => $s->id,
            'kind' => strtoupper($s->kind),
            'name' => $s->name,
            'elevationMeters' => $s->elevationMeters,
            'latitude' => $s->latitude,
            'longitude' => $s->longitude,
            'visitCount' => $s->visitCount,
            'firstVisitAt' => self::time($s->firstVisitAt),
            'lastVisitAt' => self::time($s->lastVisitAt),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function pendingOf(mixed $activity): array
    {
        $id = ActivityId::from(is_array($activity) && is_string($activity['id'] ?? null) ? $activity['id'] : '');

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
    private function renameActivity(mixed $root, array $args): array
    {
        $input = self::input($args);
        $result = $this->rename->run(new RenameCommand(
            self::string($input, 'id'),
            self::string($input, 'name'),
            is_string($input['description'] ?? null) ? $input['description'] : null,
        ));

        return match (true) {
            $result instanceof Activity => $this->sending($result),
            $result instanceof ActivityNotFound => self::notFound(['input', 'id']),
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
    private function resendActivityName(mixed $root, array $args): array
    {
        $result = $this->resend->run(self::string($args, 'id'));

        return $result instanceof Activity ? $this->sending($result) : self::notFound(['id']);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function keepActivityOffSite(mixed $root, array $args): array
    {
        $result = $this->keepOffSite->run(
            self::string($args, 'id'),
            ($args['isOff'] ?? null) === true,
            $this->clock->now(),
        );

        return $result instanceof Activity ? $this->shown($result) : self::notFound(['id']);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function showSiteRoutes(mixed $root, array $args): array
    {
        $this->showSiteRoutes->run(($args['isShown'] ?? null) === true, $this->clock->now());

        return ['siteRoutes' => $this->siteRoutes(), 'userErrors' => []];
    }

    /** @return array<string, mixed> */
    private function siteRoutes(): array
    {
        $status = $this->siteRoutes->status();

        return [
            'isShown' => $status->isShown,
            'routeCount' => $status->routeCount,
            'renewedAt' => $status->renewedAt === null ? null : self::time($status->renewedAt),
        ];
    }

    /**
     * The activity whose name is owed; the worker sends it to Strava and Ride with GPS at once.
     *
     * @return array<string, mixed>
     */
    private function sending(Activity $activity): array
    {
        $this->bus->dispatch(new PushTitlesRequested());

        return $this->shown($activity);
    }

    /** @return array<string, mixed> */
    private function shown(Activity $activity): array
    {
        return [
            'activity' => self::activityOrNull($this->list->one($activity->id->asString())),
            'userErrors' => [],
        ];
    }

    /**
     * @param list<string> $path
     * @return array<string, mixed>
     */
    private static function notFound(array $path): array
    {
        return [
            'activity' => null,
            'userErrors' => [['path' => $path, 'code' => 'NOT_FOUND', 'message' => 'No activity with this id.']],
        ];
    }

    /** @return ?array{id: string} */
    private function fileOf(mixed $activity): ?array
    {
        $path = is_array($activity) && is_string($activity['filePath'] ?? null) ? $activity['filePath'] : null;
        $id = $path === null ? null : $this->fileReferences->idOf($path);

        return $id === null ? null : ['id' => $id];
    }

    /** @return array<string, mixed> */
    private static function target(TitleTargetAccount $account): array
    {
        return [
            'name' => $account->name(),
            'connected' => $account->connected(),
        ];
    }

    /** @return array<string, mixed> */
    private function start(object $job): array
    {
        $this->bus->dispatch($job);

        return ['started' => true, 'userErrors' => []];
    }

    /** @return array<string, mixed> */
    private function garminStatus(): array
    {
        $last = $this->syncStatus->last();
        $expires = $this->garminKey->expiresAt();
        try {
            $keySet = $this->garminKey->current() !== null;
        } catch (RuntimeException) {
            // connections did not answer: shown as not set, the sync says why
            $keySet = false;
        }

        return [
            'keySet' => $keySet,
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
        return $view === null ? null : self::shape($view);
    }

    /** @return array<string, mixed> */
    private static function shape(ActivityView $v): array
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
            'isOffSite' => $v->isOffSite,
            'links' => [
                'garmin' => $v->garminId === null ? null
                    : 'https://connect.garmin.com/modern/activity/' . rawurlencode($v->garminId),
                'strava' => $v->stravaId === null ? null
                    : 'https://www.strava.com/activities/' . rawurlencode($v->stravaId),
                'ridewithgps' => $v->rideWithGpsId === null ? null
                    : 'https://ridewithgps.com/trips/' . rawurlencode($v->rideWithGpsId),
            ],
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

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function input(array $args): array
    {
        $input = is_array($args['input'] ?? null) ? $args['input'] : [];

        return array_filter($input, is_string(...), ARRAY_FILTER_USE_KEY);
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
