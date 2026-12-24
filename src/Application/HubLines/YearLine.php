<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Application\ActivityTotals\ReadModel\Totals;
use App\Application\ActivityTotals\ReadModel\TotalsGroup;
use App\Application\FindTowns\FindTowns;
use App\Application\ListActivities\ReadModel\ActivityFilter;
use App\Domain\Activity;
use App\Domain\SummitVisits;
use App\Domain\TownVisits;
use DateTimeZone;

use function Safe\preg_match;

/**
 * The distance, the climbing and the number of different summits and towns of the activity's year so
 * far, up to and with itself, so a later activity never changes them:
 * `🚴 2027: ➡️ 1,234 km • ⬆️ 12,345 m • ⛰️ 12 • 🏘️ 120` for rides, `🦶 …` for walks, hikes and runs,
 * `🏊 …` for swims, none for other sports. What is nothing is left out.
 * Virtual rides count in the rides, as in Strava's own totals, but have no line themselves: the app
 * they were ridden in writes their description.
 */
final readonly class YearLine implements HubLine
{
    private const string SUMMITS = '⛰️ ';
    private const string TOWNS = '🏘️ ';
    private const string DISTANCE = '➡️ ';
    private const string CLIMBING = '⬆️ ';
    /** Under this many kilometers one decimal is shown. */
    private const float SHORT_KILOMETERS = 10.0;
    /** Garmin's sports by the sign of their yearly totals. */
    private const array SPORTS = [
        '🚴' => [
            'cycling', 'road_biking', 'mountain_biking', 'gravel_cycling', 'cyclocross', 'downhill_biking',
            'recumbent_cycling', 'e_bike_fitness', 'e_bike_mountain',
        ],
        '🦶' => [
            'walking', 'casual_walking', 'speed_walking', 'hiking', 'rucking', 'mountaineering', 'running',
            'street_running', 'trail_running', 'track_running', 'ultra_run', 'obstacle_run',
        ],
        '🏊' => ['swimming', 'lap_swimming', 'open_water_swimming'],
    ];

    /** Those that count in the totals of a sign without a line of their own. */
    private const array COUNTED_TOO = ['🚴' => ['virtual_ride'], '🦶' => [], '🏊' => []];

    public function __construct(private SummitVisits $summits, private TownVisits $towns, private Totals $totals)
    {
    }

    public function of(Activity $activity): ?string
    {
        // Without a recording there is nothing to look for summits in; otherwise the totals wait for
        // them, so that all is sent at once.
        $isWaiting = $activity->filePath !== null && $this->summits->of($activity->id) === null;

        return $isWaiting ? null : $this->yearSoFar($activity);
    }

    public function recognizes(string $line): bool
    {
        $totals = '/^(🚴|🦶|🏊) \d{4}: (➡️|⬆️) [\d,.]+ k?m( • ⬆️ [\d,]+ m)?( • ⛰️ [\d,]+)?( • 🏘️ [\d,]+)?$/u';

        return preg_match($totals, $line) === 1;
    }

    private function yearSoFar(Activity $activity): ?string
    {
        foreach (self::SPORTS as $sign => $sports) {
            if (!in_array($activity->sport->asString(), $sports, true)) {
                continue;
            }
            $start = $activity->startedAt->setTimezone(new DateTimeZone('UTC'));
            $newYear = $start->modify('first day of January midnight');
            $soFar = new ActivityFilter($newYear, $start->modify('+1 second'));
            $counted = [...$sports, ...self::COUNTED_TOO[$sign]];
            $kilometers = $climbing = 0.0;
            foreach ($this->totals->totals($soFar, TotalsGroup::Sport) as $row) {
                if (in_array($row->key, $counted, true)) {
                    $kilometers += $row->distanceMeters / 1000;
                    $climbing += $row->elevationGainMeters;
                }
            }
            $totals = [];
            if (round($kilometers, 1) > 0) {
                $decimals = $kilometers < self::SHORT_KILOMETERS ? 1 : 0;
                $totals[] = self::DISTANCE . number_format($kilometers, $decimals) . ' km';
            }
            if (round($climbing) >= 1) {
                $totals[] = self::CLIMBING . number_format($climbing) . ' m';
            }

            $summits = $this->summits->countReached($counted, $newYear, $start);
            if ($summits > 0) {
                $totals[] = self::SUMMITS . number_format($summits);
            }
            // While the history is being looked through, the number would be too low.
            $towns = $this->towns->checkedUntil($start, FindTowns::SPORTS_LEFT_OUT)
                ? $this->towns->countReached($counted, $newYear, $start)
                : 0;
            if ($towns > 0) {
                $totals[] = self::TOWNS . number_format($towns);
            }

            return $totals === [] ? null : sprintf('%s %s: %s', $sign, $start->format('Y'), implode(' • ', $totals));
        }

        return null;
    }
}
