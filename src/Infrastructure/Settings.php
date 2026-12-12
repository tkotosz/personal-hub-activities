<?php

declare(strict_types=1);

namespace App\Infrastructure;

interface Settings
{
    public function get(string $key): ?string;

    public function set(string $key, ?string $value): void;
}
