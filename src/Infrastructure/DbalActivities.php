<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityAlreadyExists;
use App\Domain\ActivityId;
use App\Domain\ActivityName;
use App\Domain\ActivitySource;
use App\Domain\Description;
use App\Domain\GarminActivityId;
use App\Domain\Sport;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use RuntimeException;
use Symfony\Component\Uid\UuidV7;

/** The store in PostgreSQL (table `activities`). */
final readonly class DbalActivities implements Activities
{
    private const string COLUMNS = 'id, source, garmin_id, sport, started_at, duration_seconds, distance_meters,'
        . ' elevation_gain_meters, name, description, garmin_name, garmin_description, file_path';

    private const string TIME = 'Y-m-d\TH:i:s.uP';

    public function __construct(private Connection $db)
    {
    }

    public function nextId(DateTimeImmutable $startedAt): ActivityId
    {
        return ActivityId::fromStored(UuidV7::generate($startedAt));
    }

    public function add(Activity $activity): void
    {
        try {
            $this->db->executeStatement(
                'INSERT INTO activities (' . self::COLUMNS . ', created_at, updated_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now(), now())',
                self::row($activity),
            );
        } catch (UniqueConstraintViolationException $e) {
            if ($activity->garminId !== null) {
                throw ActivityAlreadyExists::withGarminId($activity->garminId);
            }
            throw $e;
        }
    }

    public function update(Activity $activity): void
    {
        $changed = $this->db->executeStatement(
            'UPDATE activities SET garmin_id = ?, name = ?, description = ?, garmin_name = ?, garmin_description = ?,'
            . ' elevation_gain_meters = ?, updated_at = now() WHERE id = ?',
            [
                $activity->garminId?->asString(),
                $activity->name->asString(),
                $activity->description->asString(),
                $activity->garminName,
                $activity->garminDescription,
                $activity->elevationGainMeters,
                $activity->id->asString(),
            ],
        );
        if ($changed !== 1) {
            throw new RuntimeException('No such activity to update: ' . $activity->id->asString());
        }
    }

    public function get(ActivityId $id): ?Activity
    {
        return $this->one('id = ?', [$id->asString()]);
    }

    public function byGarminId(GarminActivityId $id): ?Activity
    {
        return $this->one('garmin_id = ?', [$id->asString()]);
    }

    public function startedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        $at = $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');

        return $this->one(
            'started_at BETWEEN ?::timestamptz - make_interval(secs => ?) AND ?::timestamptz + make_interval(secs => ?)'
            . ' ORDER BY abs(extract(epoch FROM started_at - ?::timestamptz))',
            [$at, $withinSeconds, $at, $withinSeconds, $at],
        );
    }

    public function garminStartedNear(DateTimeImmutable $time, int $withinSeconds): ?Activity
    {
        $at = $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP');

        return $this->one(
            'garmin_id IS NOT NULL'
            . ' AND started_at BETWEEN ?::timestamptz - make_interval(secs => ?)'
            . ' AND ?::timestamptz + make_interval(secs => ?)'
            . ' ORDER BY abs(extract(epoch FROM started_at - ?::timestamptz))',
            [$at, $withinSeconds, $at, $withinSeconds, $at],
        );
    }

    public function all(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT ' . self::COLUMNS . ' FROM activities ORDER BY started_at DESC');

        return array_map(self::activity(...), $rows);
    }

    public function startedFrom(DateTimeImmutable $time): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM activities WHERE started_at >= ? ORDER BY started_at DESC',
            [$time->format(DATE_ATOM)],
        );

        return array_map(self::activity(...), $rows);
    }

    public function startedUntil(DateTimeImmutable $time, ?DateTimeImmutable $from = null, array $sports = []): array
    {
        $ids = $this->db->fetchFirstColumn(
            'SELECT id FROM activities WHERE started_at <= :until'
            . ($from === null ? '' : ' AND started_at >= :from')
            . ($sports === [] ? '' : ' AND sport IN (:sports)')
            . ' ORDER BY started_at DESC',
            [
                'until' => $time->format(self::TIME),
                ...($from === null ? [] : ['from' => $from->format(self::TIME)]),
                ...($sports === [] ? [] : ['sports' => $sports]),
            ],
            $sports === [] ? [] : ['sports' => ArrayParameterType::STRING],
        );

        return array_map(static fn (mixed $id): ActivityId => ActivityId::fromStored(is_string($id) ? $id : ''), $ids);
    }

    public function fromStravaExport(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM activities WHERE source = ? ORDER BY started_at',
            [ActivitySource::StravaExport->value],
        );

        return array_map(self::activity(...), $rows);
    }

    public function remove(ActivityId $id): void
    {
        $this->db->executeStatement('DELETE FROM activities WHERE id = ?', [$id->asString()]);
    }

    /** @param list<mixed> $params */
    private function one(string $where, array $params): ?Activity
    {
        $row = $this->db->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM activities WHERE ' . $where . ' LIMIT 1',
            $params,
        );

        return $row === false ? null : self::activity($row);
    }

    /** @return list<scalar|null> */
    private static function row(Activity $a): array
    {
        return [
            $a->id->asString(),
            $a->source->value,
            $a->garminId?->asString(),
            $a->sport->asString(),
            $a->startedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:sP'),
            $a->durationSeconds,
            $a->distanceMeters,
            $a->elevationGainMeters,
            $a->name->asString(),
            $a->description->asString(),
            $a->garminName,
            $a->garminDescription,
            $a->filePath,
        ];
    }

    /**
     * A row read back; a row that is not valid is a bug in the store, not a user error.
     *
     * @param array<string, mixed> $row
     */
    public static function activity(array $row): Activity
    {
        return new Activity(
            ActivityId::fromStored(Row::string($row, 'id')),
            ActivitySource::from(Row::string($row, 'source')),
            Row::nullableString($row, 'garmin_id') === null
                ? null
                : GarminActivityId::fromTrusted(Row::string($row, 'garmin_id')),
            Sport::fromTrusted(Row::string($row, 'sport')),
            Row::time($row, 'started_at'),
            Row::int($row, 'duration_seconds'),
            Row::float($row, 'distance_meters'),
            Row::nullableFloat($row, 'elevation_gain_meters'),
            ActivityName::fromTrusted(Row::string($row, 'name')),
            Description::fromTrusted(Row::string($row, 'description')),
            Row::nullableString($row, 'garmin_name'),
            Row::nullableString($row, 'garmin_description'),
            Row::nullableString($row, 'file_path'),
        );
    }
}
