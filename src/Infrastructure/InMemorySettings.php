<?php

declare(strict_types=1);

namespace App\Infrastructure;

final class InMemorySettings implements Settings
{
    /** @var array<string, string> */
    private array $values = [];

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($this->values[$key]);

            return;
        }
        $this->values[$key] = $value;
    }
}
