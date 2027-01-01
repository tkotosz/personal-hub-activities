<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * What the owner's site gives of their routes: the switch, and the lines as they were last made. The
 * public API reads the lines from here and nothing else. There are lines only while they are shown.
 */
interface SiteRoutes
{
    /**
     * Whether they are shown. Asked before the activities are read to make the lines, and before the
     * switch is changed: others wait here until the transaction this runs in ends, so nobody writes
     * lines made from what another one has changed meanwhile.
     */
    public function lock(): bool;

    /** Turns them on, without lines until `write()`. Lines that are there stay. */
    public function show(): void;

    /** Turns them off: the lines are deleted. */
    public function hide(): void;

    /**
     * Keeps the lines, in place of those before, when they are others. Only while they are shown.
     *
     * @return bool whether they were others
     */
    public function write(SiteLines $lines, DateTimeImmutable $at): bool;

    public function status(): SiteRoutesStatus;

    /** @return ?list<string> null while they are not shown */
    public function lines(): ?array;
}
