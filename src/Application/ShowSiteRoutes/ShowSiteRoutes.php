<?php

declare(strict_types=1);

namespace App\Application\ShowSiteRoutes;

use App\Application\RenewSiteRoutes\RenewSiteRoutes;
use App\Domain\SiteRoutes;
use App\Domain\Transaction;
use DateTimeImmutable;

/** The owner shows their routes on their site, or takes them off: what was public is deleted at once. */
final readonly class ShowSiteRoutes
{
    public function __construct(
        private SiteRoutes $siteRoutes,
        private RenewSiteRoutes $renew,
        private Transaction $transaction,
    ) {
    }

    public function run(bool $isShown, DateTimeImmutable $now): void
    {
        $this->transaction->run(function () use ($isShown, $now): void {
            $this->siteRoutes->lock();
            if (!$isShown) {
                $this->siteRoutes->hide();

                return;
            }
            $this->siteRoutes->show();
            $this->renew->run($now);
        });
    }
}
