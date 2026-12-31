<?php

declare(strict_types=1);

namespace App\Application\HubLines;

use App\Application\TitleTargets;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Description;
use App\Domain\PendingPush;
use App\Domain\ReachedPlaces;
use App\Domain\SentLines;
use App\Domain\TitlePushes;
use DateInterval;
use DateTimeImmutable;
use Exception;
use RuntimeException;

/**
 * The lines the hub adds below the owner's description on Strava: the summits, the weather. The
 * hub's own description stays the owner's text; the two are joined only when they are sent.
 *
 * Strava takes a whole description, never an addition, so whatever stands there is replaced. That is
 * why only activities that started from a set time on get lines (the day the owner's other apps
 * that write there are off): an older one keeps what it has.
 *
 * A name never waits for its lines. Lines that turn up, change or go away after a push are noticed
 * by comparing them with the ones last sent (SentLines), and are sent with the next push. While the summits and
 * towns are not known, nothing is compared and the lines last sent go along with a name.
 */
final readonly class HubLines
{
    private const string TARGET = TitleTargets::STRAVA;
    /** Lines of older activities are not compared any more: a new peak on the map renames no old ride. */
    private const string COMPARED_FOR = 'P30D';

    /** Lines go to activities that started then or later; null: to none. */
    public ?DateTimeImmutable $from;

    /**
     * @param iterable<HubLine> $lines in the order they are written
     * @param string $from ISO 8601, with an offset where it is not UTC; empty: no lines
     */
    public function __construct(
        private iterable $lines,
        private SentLines $sent,
        private Activities $activities,
        private TitlePushes $pushes,
        private ReachedPlaces $places,
        string $from,
    ) {
        try {
            $this->from = $from === '' ? null : new DateTimeImmutable($from);
        } catch (Exception $e) {
            throw new RuntimeException(sprintf('Lines cannot start from "%s": not a date.', $from), 0, $e);
        }
    }

    /**
     * The lines an activity gets on a target; null when it gets none there, whatever they are. While they are not
     * known they are those last sent: a name does not wait for them, and what stands there stays.
     */
    public function linesFor(Activity $activity, string $target): ?string
    {
        return $target === self::TARGET && $this->has($activity)
            ? $this->linesOf($activity) ?? $this->sent->of($activity->id)
            : null;
    }

    /**
     * The description a target is sent with the name; null: the one it has is left alone.
     *
     * @param ?string $lines of `linesFor()`
     */
    public function descriptionWith(Activity $activity, ?string $lines): ?string
    {
        $own = $activity->sendsDescription() ? $activity->description->asString() : null;
        if ($lines === null) {
            return $own;
        }
        if ($lines === '') {
            // lines sent before have to go, also when nothing takes their place
            return $own ?? ($this->sent->of($activity->id) === '' ? null : '');
        }

        return $own === null || $own === '' ? $lines : $own . "\n\n" . $lines;
    }

    /**
     * The target has these lines now, or never will.
     *
     * @param ?string $lines of `linesFor()`, as they were sent
     */
    public function settled(Activity $activity, ?string $lines): void
    {
        if ($lines !== null) {
            $this->sent->remember($activity->id, $lines);
        }
    }

    /** Owes a push for each recent activity whose lines are not the ones last sent. */
    public function oweChanged(DateTimeImmutable $now): void
    {
        if ($this->from === null) {
            return;
        }
        $since = max($this->from, $now->sub(new DateInterval(self::COMPARED_FOR)));
        foreach ($this->activities->startedFrom($since) as $activity) {
            // one already owed takes the lines along, and keeps its wait after a failure
            $isOwed = array_any(
                $this->pushes->pendingFor($activity->id),
                static fn (PendingPush $p): bool => $p->target === self::TARGET,
            );
            $lines = $isOwed ? null : $this->linesOf($activity);
            if ($lines !== null && $lines !== $this->sent->of($activity->id)) {
                $this->pushes->owe($activity->id, self::TARGET);
            }
        }
    }

    /** A description that was on Strava (its export), without the hub's lines at its end. */
    public function withoutLines(Description $description): Description
    {
        $text = explode("\n", $description->asString());
        while ($text !== [] && $this->isOwn(trim($text[count($text) - 1]))) {
            array_pop($text);
        }

        return Description::fromTrusted(implode("\n", $text));
    }

    private function has(Activity $activity): bool
    {
        return $this->from !== null && $activity->startedAt >= $this->from;
    }

    /**
     * Null: not known now, as nobody can say which places it reached, or whether an earlier activity did. What
     * is missing would be taken off Strava, so the lines are then neither compared nor changed.
     */
    private function linesOf(Activity $activity): ?string
    {
        $places = $this->places->known();
        if ($places === null || !$places->hasAll($this->activities->startedUntil($activity->startedAt))) {
            return null;
        }
        $lines = [];
        foreach ($this->lines as $line) {
            $lines[] = $line->of($activity, $places);
        }

        return implode("\n", array_filter($lines, static fn (?string $line): bool => $line !== null));
    }

    private function isOwn(string $line): bool
    {
        foreach ($this->lines as $kind) {
            if ($kind->recognizes($line)) {
                return true;
            }
        }

        return false;
    }
}
