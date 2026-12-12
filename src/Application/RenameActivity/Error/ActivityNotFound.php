<?php

declare(strict_types=1);

namespace App\Application\RenameActivity\Error;

final readonly class ActivityNotFound
{
    public function __construct(public string $id)
    {
    }
}
