<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\InMemoryActivities;
use App\Infrastructure\InMemoryEvents;
use App\Infrastructure\SearchedActivities;
use App\Tests\TestActivity;
use PHPUnit\Framework\TestCase;

/**
 * The store announcing its changes to the search service: an activity added or updated sends its
 * whole search document, one removed is deleted; reading sends nothing.
 */
final class SearchedActivitiesTest extends TestCase
{
    public function testEachChangeSendsTheActivitysSearchDocument(): void
    {
        $events = new InMemoryEvents();
        $activities = new SearchedActivities(new InMemoryActivities(), $events);
        $activity = TestActivity::fromGarmin('101', '2026-12-10T08:00:00+01:00', 'Budapest Cycling');

        $activities->add($activity);
        $activities->update($activity);
        $activities->get($activity->id);
        $activities->remove($activity->id);

        $id = $activity->id->asString();
        $updated = 'activities.searchDocument.updated';
        self::assertSame(
            [$updated, $updated, 'activities.searchDocument.deleted'],
            array_column($events->recorded, 'type'),
        );
        self::assertSame([
            'type' => 'activity',
            'id' => $id,
            'title' => 'Budapest Cycling',
            'text' => 'cycling',
            'link' => "/activities/$id",
            'date' => '2026-12-10T07:00:00.000Z',
        ], $events->recorded[0]['data']);
        self::assertSame(['type' => 'activity', 'id' => $id], $events->recorded[2]['data']);
        self::assertSame($id, $events->recorded[2]['subject']);
    }
}
