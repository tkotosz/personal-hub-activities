<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The weather of each activity, looked up once. */
interface ActivityWeathers
{
    /**
     * The activities whose weather was not looked up yet, newest first: with a file, not of the
     * given sports, and not to be tried again only later.
     *
     * @param list<string> $sportsLeftOut
     * @return list<ActivityId>
     */
    public function due(array $sportsLeftOut, DateTimeImmutable $now, int $limit): array;

    /** @param ?ActivityWeather $weather null when none is known, now or later */
    public function record(ActivityId $activity, ?ActivityWeather $weather): void;

    /** The source failed: not tried again before the given time. Weather already known stays. */
    public function retryAfter(ActivityId $activity, DateTimeImmutable $next): void;

    public function of(ActivityId $activity): ?ActivityWeather;
}
