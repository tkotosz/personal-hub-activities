<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

final class ActivityAlreadyExists extends RuntimeException
{
    public static function withGarminId(GarminActivityId $id): self
    {
        return new self(sprintf('An activity with Garmin id %s is already kept.', $id->asString()));
    }
}
