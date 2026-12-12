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
    public function __construct(
        public ActivityId $id,
        public ActivitySource $source,
        public ?GarminActivityId $garminId,
        public Sport $sport,
        public DateTimeImmutable $startedAt,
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
     * hub's alone. A missing description (null) says nothing.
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
        $changed = !$name->equals($this->name) || !$description->equals($this->description);
        $seen = $this->with(
            name: $name,
            description: $description,
            garminName: $garminName->asString(),
            garminDescription: $garminDescription?->asString() ?? $this->garminDescription,
        );

        return [$seen, $changed];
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

    private function with(
        ?ActivityName $name = null,
        ?Description $description = null,
        ?string $garminName = null,
        ?string $garminDescription = null,
    ): self {
        return new self(
            $this->id,
            $this->source,
            $this->garminId,
            $this->sport,
            $this->startedAt,
            $this->durationSeconds,
            $this->distanceMeters,
            $this->elevationGainMeters,
            $name ?? $this->name,
            $description ?? $this->description,
            $garminName ?? $this->garminName,
            $garminDescription ?? $this->garminDescription,
            $this->filePath,
        );
    }
}
