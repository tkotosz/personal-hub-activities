<?php

declare(strict_types=1);

namespace App\Application\RenewSiteRoutes;

use App\Domain\SiteActivities;
use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Domain\Transaction;
use DateTimeImmutable;

/**
 * Makes the routes on the owner's site anew, when they are shown: once a night, and in the same
 * transaction as a change of the owner's that takes something off them or puts it on.
 *
 * Not on it: activities the owner keeps off, virtual rides and runs (their track is on the virtual road, not
 * where the owner was), and what ended less than 24 hours ago, so nobody sees where the owner is.
 */
final readonly class RenewSiteRoutes
{
    public const array SPORTS_LEFT_OUT = ['virtual_ride', 'virtual_run'];
    private const string NOT_BEFORE = '-24 hours';

    public function __construct(
        private SiteRoutes $siteRoutes,
        private SiteActivities $activities,
        private Transaction $transaction,
    ) {
    }

    /** @return bool whether they are others now */
    public function run(DateTimeImmutable $now): bool
    {
        return $this->transaction->run(fn (): bool => $this->siteRoutes->lock() && $this->siteRoutes->write(
            SiteLines::of($this->activities->routes($now->modify(self::NOT_BEFORE), self::SPORTS_LEFT_OUT)),
            $now,
        ));
    }
}
