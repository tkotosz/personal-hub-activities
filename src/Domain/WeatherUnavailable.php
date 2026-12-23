<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** The source of the weather did not answer, or with something that is no weather: ask again later. */
final class WeatherUnavailable extends RuntimeException
{
}
