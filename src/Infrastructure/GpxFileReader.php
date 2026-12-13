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
 * Reads a GPX file (GPS Exchange Format), as Strava exports the activities recorded in its own
 * app: the track's points (`trkpt`: `lat`, `lon`, `ele`, `time`, and heart rate, cadence and power
 * from Garmin's TrackPointExtension or Strava's own extension elements). GPX has no summary: no
 * sport, time, distance or climbing. The start is the first point's time, else the file's
 * `metadata/time` (a file without points, such as an indoor workout's). Points without a time are
 * left out; routes (`rte`) and waypoints (`wpt`) are not an activity's track.
 */
final class GpxFileReader implements ActivityFileReader
{
    public function read(string $contents): Recording
    {
        $points = [];
        $metadataTime = null;
        $section = null;
        $rooted = false;
        foreach (XmlFile::elements(Gzip::unpacked($contents)) as $reader) {
            if ($reader->depth === 0) {
                if ($reader->localName !== 'gpx') {
                    throw new UnreadableFile('Not a GPX file.');
                }
                $rooted = true;
            } elseif ($reader->depth === 1) {
                $section = $reader->localName;
            } elseif ($reader->localName === 'trkpt') {
                $point = self::point(XmlFile::expanded($reader));
                if ($point !== null) {
                    $points[] = $point;
                }
            } elseif ($reader->depth === 2 && $section === 'metadata' && $reader->localName === 'time') {
                $metadataTime = XmlFile::time(XmlFile::expanded($reader)->textContent);
            }
        }
        if (!$rooted) {
            throw new UnreadableFile('Not a GPX file.');
        }

        return new Recording(null, $points[0]->time ?? $metadataTime, null, null, null, new Track($points));
    }

    public function formatOf(string $contents): ActivityFileFormat
    {
        if (XmlFile::rootOf(Gzip::unpacked($contents)) !== 'gpx') {
            throw new UnreadableFile('Not a GPX file.');
        }

        return ActivityFileFormat::Gpx;
    }

    public function plain(string $contents): string
    {
        return Gzip::unpacked($contents);
    }

    public function startOf(string $contents): ?DateTimeImmutable
    {
        return $this->read($contents)->startedAt;
    }

    private static function point(DOMElement $trkpt): ?TrackPoint
    {
        $time = XmlFile::time(XmlFile::child($trkpt, 'time')?->textContent);
        if ($time === null) {
            return null;
        }

        return new TrackPoint(
            $time,
            XmlFile::float($trkpt->getAttribute('lat')),
            XmlFile::float($trkpt->getAttribute('lon')),
            XmlFile::float(XmlFile::child($trkpt, 'ele')?->textContent),
            XmlFile::int(XmlFile::descendantText($trkpt, 'hr')),
            XmlFile::int(XmlFile::descendantText($trkpt, 'power')),
            XmlFile::int(XmlFile::descendantText($trkpt, 'cad')),
        );
    }
}
