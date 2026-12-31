<?php

declare(strict_types=1);

use App\Tests\Application\ActivitiesContext;
use App\Tests\Application\ActivityLinksContext;
use App\Tests\Application\ActivityOverviewContext;
use App\Tests\Application\ActivityTotalsContext;
use App\Tests\Application\ClockContext;
use App\Tests\Application\FindEndsContext;
use App\Tests\Application\FindSummitsContext;
use App\Tests\Application\FindTownsContext;
use App\Tests\Application\FindWeatherContext;
use App\Tests\Application\GarminContext;
use App\Tests\Application\HubLinesContext;
use App\Tests\Application\ImportGarminExportContext;
use App\Tests\Application\ImportStravaExportContext;
use App\Tests\Application\ListSummitsContext;
use App\Tests\Application\MatchCopiesContext;
use App\Tests\Application\MergeDuplicatesContext;
use App\Tests\Application\PeaksContext;
use App\Tests\Application\RenameActivityContext;
use App\Tests\Application\ResendNameContext;
use App\Tests\Application\ResendSearchDocumentsContext;
use App\Tests\Application\SiteRoutesContext;
use App\Tests\Application\SyncActivitiesContext;
use App\Tests\Application\TitlePushesContext;
use App\Tests\Application\TownsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), run through the
// use cases on the application's own container in its `memory` environment (in-memory adapters,
// fakes for Garmin and the title targets; TestContainer, made anew for each scenario). Behat gives
// each context, and each step, the services they name by type. Shared contexts first.
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            ClockContext::class,
            ActivitiesContext::class,
            GarminContext::class,
            SyncActivitiesContext::class,
            RenameActivityContext::class,
            ResendNameContext::class,
            TitlePushesContext::class,
            ImportStravaExportContext::class,
            ImportGarminExportContext::class,
            MergeDuplicatesContext::class,
            ActivityOverviewContext::class,
            ActivityTotalsContext::class,
            ActivityLinksContext::class,
            MatchCopiesContext::class,
            ResendSearchDocumentsContext::class,
            PeaksContext::class,
            FindSummitsContext::class,
            ListSummitsContext::class,
            TownsContext::class,
            FindTownsContext::class,
            FindWeatherContext::class,
            FindEndsContext::class,
            HubLinesContext::class,
            SiteRoutesContext::class,
        ),
    ),
);
