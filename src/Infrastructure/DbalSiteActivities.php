<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityId;
use App\Domain\SiteActivities;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** The owner's choice for each activity (`activities.is_off_site`), and the routes (`activity_ends`). */
final readonly class DbalSiteActivities implements SiteActivities
{
    public function __construct(private Connection $db)
    {
    }

    public function isKeptOff(ActivityId $activity): bool
    {
        return $this->db->fetchOne(
            'SELECT is_off_site FROM activities WHERE id = ?::uuid',
            [$activity->asString()],
        ) === true;
    }

    public function keepOff(ActivityId $activity, bool $isOff): bool
    {
        return $this->db->executeStatement(
            'UPDATE activities SET is_off_site = :off WHERE id = :id AND is_off_site <> :off',
            ['off' => $isOff, 'id' => $activity->asString()],
            ['off' => ParameterType::BOOLEAN],
        ) === 1;
    }

    public function routes(DateTimeImmutable $endedUntil, array $sportsLeftOut): iterable
    {
        $rows = $this->db->iterateAssociative(
            'SELECT e.route FROM activities a JOIN activity_ends e ON e.activity_id = a.id'
            . " WHERE NOT a.is_off_site AND e.route <> '[]'"
            . ' AND a.started_at + make_interval(secs => a.duration_seconds) <= :until::timestamptz'
            . ($sportsLeftOut === [] ? '' : ' AND a.sport NOT IN (:sports)'),
            [
                'until' => $endedUntil->format('Y-m-d\TH:i:s.uP'),
                ...($sportsLeftOut === [] ? [] : ['sports' => $sportsLeftOut]),
            ],
            $sportsLeftOut === [] ? [] : ['sports' => ArrayParameterType::STRING],
        );
        foreach ($rows as $row) {
            yield Row::nullableTexts($row, 'route') ?? [];
        }
    }
}
