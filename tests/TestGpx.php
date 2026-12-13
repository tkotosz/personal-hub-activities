<?php

declare(strict_types=1);

namespace App\Tests;

/** Builds small GPX files for tests, laid out as Strava exports them. */
final class TestGpx
{
    private function __construct()
    {
    }

    /**
     * @param list<array{
     *     time?: string, lat?: float, lon?: float, ele?: float, hr?: int, cad?: int, power?: int,
     * }> $points
     */
    public static function of(array $points, ?string $metadataTime = null): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<gpx creator="StravaGPX" version="1.1" xmlns="http://www.topografix.com/GPX/1/1"'
            . ' xmlns:gpxtpx="http://www.garmin.com/xmlschemas/TrackPointExtension/v1">' . "\n";
        if ($metadataTime !== null) {
            $xml .= " <metadata>\n  <time>{$metadataTime}</time>\n </metadata>\n";
        }
        // a waypoint's time is not the activity's
        $xml .= ' <wpt lat="1" lon="1"><time>2000-01-01T00:00:00Z</time></wpt>' . "\n";
        $xml .= " <trk>\n  <name>Test</name>\n  <type>cycling</type>\n  <trkseg>\n";
        foreach ($points as $point) {
            $xml .= sprintf('   <trkpt lat="%s" lon="%s">', $point['lat'] ?? '', $point['lon'] ?? '');
            $xml .= isset($point['ele']) ? "<ele>{$point['ele']}</ele>" : '';
            $xml .= isset($point['time']) ? "<time>{$point['time']}</time>" : '';
            $extensions = (isset($point['hr']) ? "<gpxtpx:hr>{$point['hr']}</gpxtpx:hr>" : '')
                . (isset($point['cad']) ? "<gpxtpx:cad>{$point['cad']}</gpxtpx:cad>" : '');
            if ($extensions !== '') {
                $extensions = "<gpxtpx:TrackPointExtension>{$extensions}</gpxtpx:TrackPointExtension>";
            }
            $extensions = (isset($point['power']) ? "<power>{$point['power']}</power>" : '') . $extensions;
            $xml .= $extensions !== '' ? "<extensions>{$extensions}</extensions>" : '';
            $xml .= "</trkpt>\n";
        }

        return $xml . "  </trkseg>\n </trk>\n</gpx>\n";
    }
}
