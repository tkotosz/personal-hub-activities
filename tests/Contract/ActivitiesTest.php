<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\ActivityAlreadyExists;
use App\Domain\ActivityId;
use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\GarminActivityId;
use App\Infrastructure\DbalActivities;
use App\Infrastructure\InMemoryActivities;
use App\Tests\TestActivity;
use App\Tests\TestDatabase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The store behaves the same in PostgreSQL and in memory (what the application tests run on). */
final class ActivitiesTest extends TestCase
{
    /** @return iterable<string, array{Closure(): Activities}> */
    public static function stores(): iterable
    {
        yield 'in memory' => [static fn (): Activities => new InMemoryActivities()];
        yield 'PostgreSQL' => [static fn (): Activities => new DbalActivities(TestDatabase::emptied())];
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testKeepsAndGivesBackAnActivityAsItWas(Closure $store): void
    {
        $activities = $store();
        $activity = TestActivity::fromGarmin(
            '101',
            '2026-12-10T08:00:00+01:00',
            'Ride',
            description: 'Windy',
            garminDescription: 'Windy',
            climb: null,
        );
        $activities->add($activity);

        $back = $activities->get($activity->id);
        self::assertNotNull($back);
        self::assertSame($activity->id->asString(), $back->id->asString());
        self::assertSame($activity->startedAt->getTimestamp(), $back->startedAt->getTimestamp());
        self::assertSame('Ride', $back->name->asString());
        self::assertSame('Windy', $back->description->asString());
        self::assertSame('Windy', $back->garminDescription);
        self::assertNull($back->elevationGainMeters);
        self::assertSame($activity->filePath, $back->filePath);
        self::assertSame(
            $activity->id->asString(),
            $activities->byGarminId(GarminActivityId::fromTrusted('101'))?->id->asString(),
        );
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testASecondActivityWithTheSameGarminIdIsAConflict(Closure $store): void
    {
        $activities = $store();
        $activities->add(TestActivity::fromGarmin('101', '2026-12-10T08:00:00Z', 'Ride'));
        $this->expectException(ActivityAlreadyExists::class);
        $activities->add(TestActivity::fromGarmin('101', '2026-12-11T08:00:00Z', 'Another'));
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testAnUpdateKeepsTheNewNames(Closure $store): void
    {
        $activities = $store();
        $activity = TestActivity::fromGarmin('101', '2026-12-10T08:00:00Z', 'Ride');
        $activities->add($activity);
        [$renamed] = $activity->renamed(
            ActivityName::fromTrusted('Coffee ride'),
            Description::fromTrusted('Flat white'),
        );
        $activities->update($renamed->climbedOnGarmin(696.3));

        $back = $activities->get($activity->id);
        self::assertSame(696.3, $back?->elevationGainMeters);
        self::assertSame('Coffee ride', $back->name->asString());
        self::assertSame('Flat white', $back->description->asString());
        self::assertSame('Ride', $back->garminName);
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testFindsTheClosestStartWithinTheWindow(Closure $store): void
    {
        $activities = $store();
        $activities->add(TestActivity::fromGarmin('1', '2026-12-10T08:00:00Z', 'Early'));
        $activities->add(TestActivity::fromGarmin('2', '2026-12-10T08:03:00Z', 'Late'));

        self::assertSame(
            'Late',
            $activities->startedNear(new DateTimeImmutable('2026-12-10T08:02:00Z'), 120)?->name->asString(),
        );
        self::assertSame(
            'Early',
            $activities->startedNear(new DateTimeImmutable('2026-12-10T07:59:00Z'), 120)?->name->asString(),
        );
        self::assertNull($activities->startedNear(new DateTimeImmutable('2026-12-10T08:10:00Z'), 120));
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testIdsSortAsTheActivitiesHappened(Closure $store): void
    {
        $activities = $store();
        $earlier = $activities->nextId(new DateTimeImmutable('2026-01-01T00:00:00Z'));
        $later = $activities->nextId(new DateTimeImmutable('2026-06-01T00:00:00Z'));

        self::assertLessThan(0, strcmp($earlier->asString(), $later->asString()));
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testFindsTheGarminActivityNearAStartAndListsTheExportOnes(Closure $store): void
    {
        $activities = $store();
        $garmin = TestActivity::fromGarmin('101', '2026-01-04T10:02:00Z', 'Resort Skiing');
        $export = TestActivity::fromStravaExport('9', '2026-01-04T10:02:00Z', 'Ski day');
        $older = TestActivity::fromStravaExport('8', '2025-10-30T15:29:00Z', 'Zwift');
        $activities->add($garmin);
        $activities->add($export);
        $activities->add($older);

        $near = $activities->garminStartedNear(new DateTimeImmutable('2026-01-04T10:03:00Z'), 120);
        self::assertSame($garmin->id->asString(), $near?->id->asString());
        self::assertNull($activities->garminStartedNear(new DateTimeImmutable('2025-10-30T15:29:00Z'), 120));
        self::assertSame(
            [$older->id->asString(), $export->id->asString()],
            array_map(static fn ($a): string => $a->id->asString(), $activities->fromStravaExport()),
        );

        $activities->remove($export->id);
        self::assertNull($activities->get($export->id));
        self::assertCount(1, $activities->fromStravaExport());
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testGivesEveryActivityNewestFirst(Closure $store): void
    {
        $activities = $store();
        $older = TestActivity::fromGarmin('1', '2026-12-10T08:00:00Z', 'Older');
        $newer = TestActivity::fromGarmin('2', '2026-12-11T08:00:00Z', 'Newer');
        $activities->add($older);
        $activities->add($newer);

        self::assertSame(
            ['Newer', 'Older'],
            array_map(static fn (Activity $a): string => $a->name->asString(), $activities->all()),
        );
        self::assertSame(
            ['Newer'],
            array_map(
                static fn (Activity $a): string => $a->name->asString(),
                $activities->startedFrom(new DateTimeImmutable('2026-12-11T09:00:00+01:00')),
            ),
        );
    }

    /** @param Closure(): Activities $store */
    #[DataProvider('stores')]
    public function testGivesTheIdsOfThoseUntilATime(Closure $store): void
    {
        $activities = $store();
        $ids = [];
        foreach (['2026-12-10', '2026-12-11', '2026-12-12'] as $i => $day) {
            $activity = TestActivity::fromGarmin((string) ($i + 1), "{$day}T08:00:00Z", 'Ride');
            $activities->add($activity);
            $ids[] = $activity->id->asString();
        }
        $sport = $activities->all()[0]->sport->asString();
        $second = new DateTimeImmutable('2026-12-11T09:00:00+01:00');
        $of = static fn (ActivityId ...$found): array => array_map(
            static fn (ActivityId $id): string => $id->asString(),
            $found,
        );

        self::assertSame([$ids[1], $ids[0]], $of(...$activities->startedUntil($second)));
        self::assertSame([$ids[1]], $of(...$activities->startedUntil($second, $second, [$sport, 'other'])));
        self::assertSame([], $activities->startedUntil($second, sports: ['other']));
    }
}
