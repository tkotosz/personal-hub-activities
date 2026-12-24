<?php

declare(strict_types=1);

namespace App\Domain;

/** What the sky did, in the kinds the weather service tells its forecast in (the same names). */
enum Sky: string
{
    case Clear = 'CLEAR';
    case MostlyClear = 'MOSTLY_CLEAR';
    case PartlyCloudy = 'PARTLY_CLOUDY';
    case Overcast = 'OVERCAST';
    case Fog = 'FOG';
    case Drizzle = 'DRIZZLE';
    case Rain = 'RAIN';
    case HeavyRain = 'HEAVY_RAIN';
    case Showers = 'SHOWERS';
    case FreezingRain = 'FREEZING_RAIN';
    case Snow = 'SNOW';
    case HeavySnow = 'HEAVY_SNOW';
    case Thunderstorm = 'THUNDERSTORM';
    /** Not known, or a kind this service does not know. */
    case Unknown = 'UNKNOWN';

    /** The kinds something fell in, from the least to the most worth remembering. */
    private const array WET = [
        self::Drizzle,
        self::Showers,
        self::Rain,
        self::HeavyRain,
        self::Snow,
        self::HeavySnow,
        self::FreezingRain,
        self::Thunderstorm,
    ];
    /** From the clearest: of two that are as common, the later one counts. */
    private const array DRY = [self::Clear, self::MostlyClear, self::PartlyCloudy, self::Overcast, self::Fog];
    /**
     * Millimeters in an hour that make it rain. The model tells of rain also when next to nothing
     * fell. Of the summer mornings in three cities, 15% have rain from 0.1 on, 10% from 0.2 and 9%
     * from 0.3 (measured 2026-12-24), and with 0.3 a ride known to be rainy was not.
     */
    private const float RAIN_FROM = 0.2;
    /** As water: a millimeter of snow, which are easily seen. */
    private const float SNOW_FROM = 0.1;

    /** From a WMO weather code (table 4677, the part forecasts use) and what fell in that hour. */
    public static function of(int $code, float $millimeters): self
    {
        $sky = match ($code) {
            0 => self::Clear,
            1 => self::MostlyClear,
            2 => self::PartlyCloudy,
            3 => self::Overcast,
            45, 48 => self::Fog,
            51, 53, 55 => self::Drizzle,
            61, 63 => self::Rain,
            65, 82 => self::HeavyRain,
            80, 81 => self::Showers,
            56, 57, 66, 67 => self::FreezingRain,
            71, 73, 77, 85 => self::Snow,
            75, 86 => self::HeavySnow,
            95, 96, 99 => self::Thunderstorm,
            default => self::Unknown,
        };

        $from = $sky === self::Snow || $sky === self::HeavySnow ? self::SNOW_FROM : self::RAIN_FROM;

        return in_array($sky, self::WET, true) && $millimeters < $from ? self::Overcast : $sky;
    }

    /**
     * The one sky of a whole activity: rain or snow at any point, as that is what stays in memory;
     * otherwise the most common one.
     *
     * @param list<self> $skies
     */
    public static function ofAll(array $skies): self
    {
        foreach (array_reverse(self::WET) as $wet) {
            if (in_array($wet, $skies, true)) {
                return $wet;
            }
        }
        $most = self::Unknown;
        $times = 0;
        foreach (self::DRY as $dry) {
            $count = count(array_filter($skies, static fn (self $sky): bool => $sky === $dry));
            if ($count > 0 && $count >= $times) {
                [$most, $times] = [$dry, $count];
            }
        }

        return $most;
    }
}
