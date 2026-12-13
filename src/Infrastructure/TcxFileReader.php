<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\ActivityFileFormat;
use App\Domain\ActivityFileReader;
use App\Domain\Recording;
use App\Domain\Track;
use App\Domain\TrackPoint;
use App\Domain\UnreadableFile;
use DateTimeImmutable;
use DOMElement;

/**
 * Reads a TCX file (Garmin's Training Center XML), as Strava keeps older uploads: the track's
 * points (`Trackpoint`: `Time`, `Position`, `AltitudeMeters`, `HeartRateBpm`, `Cadence`, and power
 * as `Watts` from the ActivityExtension). The start is the activity's `Id` (its start time), else
 * the first point's time. The laps' totals are not read: they are the device's, and the hub takes
 * an activity's numbers from where it came from (a Strava export's line), so no summary is given.
 * Points without a time are left out.
 */
final class TcxFileReader implements ActivityFileReader
{
    private const string ROOT = 'TrainingCenterDatabase';

    public function read(string $contents): Recording
    {
        $points = [];
        $activityStart = null;
        $rooted = false;
        foreach (XmlFile::elements(Gzip::unpacked($contents)) as $reader) {
            if ($reader->depth === 0) {
                if ($reader->localName !== self::ROOT) {
                    throw new UnreadableFile('Not a TCX file.');
                }
                $rooted = true;
            } elseif ($reader->localName === 'Trackpoint') {
                $point = self::point(XmlFile::expanded($reader));
                if ($point !== null) {
                    $points[] = $point;
                }
            } elseif ($reader->depth === 3 && $reader->localName === 'Id' && $activityStart === null) {
                // TrainingCenterDatabase > Activities > Activity > Id: when the activity started
                $activityStart = XmlFile::time(XmlFile::expanded($reader)->textContent);
            }
        }
        if (!$rooted) {
            throw new UnreadableFile('Not a TCX file.');
        }

        return new Recording(null, $activityStart ?? $points[0]->time ?? null, null, null, null, new Track($points));
    }

    public function formatOf(string $contents): ActivityFileFormat
    {
        if (XmlFile::rootOf(Gzip::unpacked($contents)) !== self::ROOT) {
            throw new UnreadableFile('Not a TCX file.');
        }

        return ActivityFileFormat::Tcx;
    }

    public function plain(string $contents): string
    {
        return Gzip::unpacked($contents);
    }

    public function startOf(string $contents): ?DateTimeImmutable
    {
        return $this->read($contents)->startedAt;
    }

    private static function point(DOMElement $trackpoint): ?TrackPoint
    {
        $time = XmlFile::time(XmlFile::child($trackpoint, 'Time')?->textContent);
        if ($time === null) {
            return null;
        }
        $position = XmlFile::child($trackpoint, 'Position');

        return new TrackPoint(
            $time,
            XmlFile::float(XmlFile::child($position, 'LatitudeDegrees')?->textContent),
            XmlFile::float(XmlFile::child($position, 'LongitudeDegrees')?->textContent),
            XmlFile::float(XmlFile::child($trackpoint, 'AltitudeMeters')?->textContent),
            XmlFile::int(XmlFile::child(XmlFile::child($trackpoint, 'HeartRateBpm'), 'Value')?->textContent),
            XmlFile::int(XmlFile::descendantText($trackpoint, 'Watts')),
            XmlFile::int(XmlFile::child($trackpoint, 'Cadence')?->textContent),
        );
    }
}
