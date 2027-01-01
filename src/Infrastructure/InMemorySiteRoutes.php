<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Domain\SiteRoutesStatus;
use DateTimeImmutable;

final class InMemorySiteRoutes implements SiteRoutes
{
    /** Null while they are not shown. */
    private ?SiteLines $lines = null;
    private ?DateTimeImmutable $renewedAt = null;

    public function lock(): bool
    {
        return $this->lines !== null;
    }

    public function show(): void
    {
        $this->lines ??= new SiteLines([], 0);
    }

    public function hide(): void
    {
        $this->lines = $this->renewedAt = null;
    }

    public function write(SiteLines $lines, DateTimeImmutable $at): bool
    {
        if ($this->lines === null) {
            return false;
        }
        $isSame = $this->lines->lines === $lines->lines && $this->lines->routeCount === $lines->routeCount;
        if ($isSame && $this->renewedAt !== null) {
            return false;
        }
        $this->lines = $lines;
        $this->renewedAt = $at;

        return true;
    }

    public function status(): SiteRoutesStatus
    {
        return new SiteRoutesStatus($this->lines !== null, $this->lines->routeCount ?? 0, $this->renewedAt);
    }

    public function lines(): ?array
    {
        return $this->lines?->lines;
    }
}
