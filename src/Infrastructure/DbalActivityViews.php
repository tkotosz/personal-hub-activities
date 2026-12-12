<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Application\ListActivities\ReadModel\ActivityPage;
use App\Application\ListActivities\ReadModel\ActivityView;
use App\Application\ListActivities\ReadModel\ActivityViews;
use Doctrine\DBAL\Connection;

use function Safe\preg_match;

final readonly class DbalActivityViews implements ActivityViews
{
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
            'SELECT * FROM activities WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . ($first + 1),
            $params,
        );
        $views = array_map(
            static fn (array $row): ActivityView => Views::of(DbalActivities::activity($row)),
            $rows,
        );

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
        $row = $this->db->fetchAssociative('SELECT * FROM activities WHERE id = ?::uuid', [$id]);

        return $row === false ? null : Views::of(DbalActivities::activity($row));
    }
}
