<?php

declare(strict_types=1);

namespace App\Tests;

/** Builds small TCX files for tests, laid out as Garmin's Training Center writes them. */
final class TestTcx
{
    private function __construct()
    {
    }

    /**
     * @param list<array{
     *     time?: string, lat?: float, lon?: float, alt?: float, hr?: int, cad?: int, watts?: int,
     * }> $points
     */
    public static function of(?string $activityId, array $points): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<TrainingCenterDatabase xmlns="http://www.garmin.com/xmlschemas/TrainingCenterDatabase/v2"'
            . ' xmlns:ns3="http://www.garmin.com/xmlschemas/ActivityExtension/v2">' . "\n"
            . " <Activities>\n  <Activity Sport=\"Other\">\n";
        $xml .= $activityId !== null ? "   <Id>{$activityId}</Id>\n" : '';
        $xml .= "   <Lap StartTime=\"{$activityId}\">\n    <TotalTimeSeconds>12277.0</TotalTimeSeconds>\n"
            . "    <DistanceMeters>10327.5</DistanceMeters>\n    <Track>\n";
        foreach ($points as $point) {
            $xml .= '     <Trackpoint>';
            $xml .= isset($point['time']) ? "<Time>{$point['time']}</Time>" : '';
            $xml .= isset($point['lat'], $point['lon'])
                ? "<Position><LatitudeDegrees>{$point['lat']}</LatitudeDegrees>"
                    . "<LongitudeDegrees>{$point['lon']}</LongitudeDegrees></Position>"
                : '';
            $xml .= isset($point['alt']) ? "<AltitudeMeters>{$point['alt']}</AltitudeMeters>" : '';
            $xml .= '<DistanceMeters>1.8</DistanceMeters>';
            $xml .= isset($point['hr']) ? "<HeartRateBpm><Value>{$point['hr']}</Value></HeartRateBpm>" : '';
            $xml .= isset($point['cad']) ? "<Cadence>{$point['cad']}</Cadence>" : '';
            $xml .= isset($point['watts'])
                ? "<Extensions><ns3:TPX><ns3:Watts>{$point['watts']}</ns3:Watts></ns3:TPX></Extensions>"
                : '';
            $xml .= "</Trackpoint>\n";
        }

        return $xml . "    </Track>\n   </Lap>\n  </Activity>\n </Activities>\n</TrainingCenterDatabase>\n";
    }
}
