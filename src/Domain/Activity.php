<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * One activity of the owner: what was done, when, where its original file is, and its name and
 * description.
 *
 * Names and descriptions are set once, anywhere: in Garmin Connect, in the hub (the admin app,
 * Claude), or from a Strava export. The latest change wins: the hub keeps the last name and
 * description it saw from Garmin apart from its own, so a new one from Garmin replaces the hub's,
 * and a rename in the hub stays until Garmin's changes again. Every change of the hub's name or
 * description is pushed to the title targets (Strava, Ride with GPS).
 */
final readonly class Activity
{
    /** Two recordings of one activity start within this many seconds of each other. */
    public const int SAME_START_SECONDS = 120;
    /** Less than this between two figures of the climbing is no correction. */
    private const float SAME_CLIMBING_METERS = 0.5;

    public function __construct(
        public ActivityId $id,
        public ActivitySource $source,
        public ?GarminActivityId $garminId,
        public Sport $sport,
        public DateTimeImmutable $startedAt,
        /** From Garmin without the pauses in the recording: not what tells when it ended (endedAt()). */
        public int $durationSeconds,
        public float $distanceMeters,
        public ?float $elevationGainMeters,
        public ActivityName $name,
        public Description $description,
        /** The last name seen on Garmin; null for an activity Garmin did not give. */
        public ?string $garminName,
        /** The last description seen on Garmin; null when Garmin gave none. */
        public ?string $garminDescription,
        /** Where its original file is in files (`activities/…`); null for a manual entry. */
        public ?string $filePath,
    ) {
    }

    /**
     * When it was over: at the last thing its file recorded, as the duration stands still at a pause.
     * The start and the duration say it for a file without times, and for an activity without a file.
     */
    public function endedAt(Track $recorded): DateTimeImmutable
    {
        return max([
            $this->startedAt->modify("+$this->durationSeconds seconds"),
            ...array_map(static fn (TrackPoint $point): DateTimeImmutable => $point->time, $recorded->points),
        ]);
    }

    /**
     * The owner renamed it in the hub. Gives the activity as it is now, and whether anything
     * changed (a rename to the same name and description changes nothing).
     *
     * @return array{self, bool}
     */
    public function renamed(ActivityName $name, Description $description): array
    {
        if ($name->equals($this->name) && $description->equals($this->description)) {
            return [$this, false];
        }

        return [$this->with(name: $name, description: $description), true];
    }

    /**
     * Garmin was read again. A name (or description) that differs from the last one seen there is
     * a rename in Garmin Connect, and becomes the hub's; one that did not change there leaves the
     * hub's alone. Garmin lists no description when an activity has none: a missing one says
     * nothing, unless Garmin had one the last time, in which case the owner cleared it there. The
     * hub's description becomes empty then, and the Garmin description seen is kept as empty text
     * (not null), which sendsDescription() reads.
     *
     * @return array{self, bool} the activity, and whether its name or description changed
     */
    public function seenOnGarmin(ActivityName $garminName, ?Description $garminDescription): array
    {
        $name = $this->name;
        $description = $this->description;
        if ($this->garminName !== $garminName->asString()) {
            $name = $garminName;
        }
        if ($garminDescription !== null && $this->garminDescription !== $garminDescription->asString()) {
            $description = $garminDescription;
        }
        $cleared = $garminDescription === null && $this->garminDescription !== null && $this->garminDescription !== '';
        if ($cleared) {
            $description = Description::empty();
        }
        $changed = !$name->equals($this->name) || !$description->equals($this->description);
        $seen = $this->with(
            name: $name,
            description: $description,
            garminName: $garminName->asString(),
            garminDescription: $cleared ? '' : ($garminDescription?->asString() ?? $this->garminDescription),
        );

        return [$seen, $changed];
    }

    /**
     * Garmin's climbing was read again. It changes there when the owner corrects it (a device that
     * measured no heights), and becomes the hub's. A missing one says nothing.
     */
    public function climbedOnGarmin(?float $elevationGainMeters): self
    {
        $same = $elevationGainMeters === null || ($this->elevationGainMeters !== null
            && abs($elevationGainMeters - $this->elevationGainMeters) < self::SAME_CLIMBING_METERS);

        return $same ? $this : $this->with(elevationGainMeters: $elevationGainMeters);
    }

    /**
     * Garmin's sport was read again. Only that an activity was virtual becomes the hub's: a file or Strava
     * may have said plain cycling or running, and its places would count as some where the owner was.
     */
    public function sportOnGarmin(Sport $garminSport): self
    {
        return $garminSport->isVirtual() && !$garminSport->equals($this->sport)
            ? $this->with(sport: $garminSport)
            : $this;
    }

    /**
     * Whether the description goes to the title targets with the name: when it has text, or when
     * it is empty because the owner cleared it in Garmin Connect. An empty one otherwise means none
     * was ever written in the hub or in Garmin, and must not wipe a note written on the target.
     */
    public function sendsDescription(): bool
    {
        return $this->description->asString() !== ''
            || ($this->garminDescription === '' && $this->garminName !== null);
    }

    /**
     * A name from the owner's Strava export. It is taken only while the activity still has the
     * name it got from Garmin: an export is old history and must not undo a rename made since. An
     * activity that came from an export got its name from it when it was added, so another import
     * leaves it alone.
     *
     * @return array{self, bool}
     */
    public function namedByExport(ActivityName $name, Description $description): array
    {
        // Only an activity from Garmin that still has Garmin's name takes the export's. One that came
        // from an export (no Garmin name) got its name from it when it was added: importing again
        // must not undo a rename made since.
        $untouched = $this->garminName !== null && $this->garminName === $this->name->asString();
        if (!$untouched) {
            return [$this, false];
        }

        return $this->renamed($name, $description);
    }

    /**
     * Garmin has this activity (found by its start time) though the hub got it elsewhere (a
     * Strava export): from now on it is the same activity there. The hub's name stays; Garmin's
     * name is remembered as the last one seen there, so only a later rename in Garmin Connect
     * replaces the hub's. So does its sport, when it is a virtual one (sportOnGarmin()).
     */
    public function linkedToGarmin(
        GarminActivityId $garminId,
        Sport $garminSport,
        ActivityName $garminName,
        ?Description $garminDescription,
    ): self {
        return new self(
            $this->id,
            $this->source,
            $garminId,
            $this->sportOnGarmin($garminSport)->sport,
            $this->startedAt,
            $this->durationSeconds,
            $this->distanceMeters,
            $this->elevationGainMeters,
            $this->name,
            $this->description,
            $garminName->asString(),
            $garminDescription?->asString(),
            $this->filePath,
        );
    }

    private function with(
        ?ActivityName $name = null,
        ?Description $description = null,
        ?string $garminName = null,
        ?string $garminDescription = null,
        ?float $elevationGainMeters = null,
        ?Sport $sport = null,
    ): self {
        return new self(
            $this->id,
            $this->source,
            $this->garminId,
            $sport ?? $this->sport,
            $this->startedAt,
            $this->durationSeconds,
            $this->distanceMeters,
            $elevationGainMeters ?? $this->elevationGainMeters,
            $name ?? $this->name,
            $description ?? $this->description,
            $garminName ?? $this->garminName,
            $garminDescription ?? $this->garminDescription,
            $this->filePath,
        );
    }
}
