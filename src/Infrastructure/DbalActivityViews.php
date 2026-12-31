<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityPage;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use App\Domain\ExternalIds;
use Doctrine\DBAL\Connection;

use function Safe\preg_match;

final readonly class DbalActivityViews implements ActivityViews
{
    /** The activity, and its ids on Strava and Ride with GPS. */
    private const string COLUMNS = 'activities.*'
        . ", (SELECT external_id FROM external_ids e WHERE e.activity_id = activities.id AND e.target = 'strava')"
        . ' AS strava_id'
        . ", (SELECT external_id FROM external_ids e WHERE e.activity_id = activities.id AND e.target = 'ridewithgps')"
        . ' AS ridewithgps_id';

    public function __construct(private Connection $db)
    {
    }

    public function page(ActivityFilter $filter, int $first, ?string $afterId): ActivityPage
    {
        [$where, $params] = DbalFilter::where($filter);
        $total = $this->db->fetchOne('SELECT count(*) FROM activities WHERE ' . $where, $params);
        if ($afterId !== null) {
            $where .= ' AND id < ?::uuid';
            $params[] = $afterId;
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM activities WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . ($first + 1),
            $params,
        );
        $views = array_map(self::view(...), $rows);

        return new ActivityPage(
            array_slice($views, 0, $first),
            count($views) > $first,
            Row::int(['count' => $total], 'count'),
        );
    }

    public function one(string $id): ?ActivityView
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $id) !== 1) {
            return null;
        }
        $row = $this->db->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM activities WHERE id = ?::uuid', [$id]);

        return $row === false ? null : self::view($row);
    }

    /** @param array<string, mixed> $row */
    private static function view(array $row): ActivityView
    {
        $ids = array_filter([
            ExternalIds::STRAVA => Row::nullableString($row, 'strava_id'),
            ExternalIds::RIDEWITHGPS => Row::nullableString($row, 'ridewithgps_id'),
        ], static fn (?string $id): bool => $id !== null);

        return Views::of(DbalActivities::activity($row), $ids, Row::bool($row, 'is_off_site'));
    }
}
