<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Tests\Fakes\FakeGarmin;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** The console way in: output and exit codes (the rules are the application tests'). */
final class CommandsTest extends TestCase
{
    public function testSyncSaysWhatCameInAndFailsWhenGarminCannotBeRead(): void
    {
        $kernel = TestContainer::kernel();
        $garmin = TestContainer::of($kernel)->get(FakeGarmin::class);
        self::assertInstanceOf(FakeGarmin::class, $garmin);
        $garmin->has(TestActivity::listed('1', '2026-12-10T08:00:00Z', 'Ride'));
        $sync = new CommandTester(new Application($kernel)->find('activities:sync'));

        self::assertSame(0, $sync->execute([]));
        self::assertStringContainsString('Added 1, renamed 0, left for the next run 0.', $sync->getDisplay());

        $garmin->failsWith('Garmin is down.');
        self::assertSame(1, $sync->execute([]));
        self::assertStringContainsString('Garmin is down.', $sync->getDisplay());
    }


    public function testImportFailsOnWhatIsNotAnExport(): void
    {
        $import = new CommandTester(new Application(TestContainer::kernel())->find('activities:import-strava-export'));
        self::assertSame(1, $import->execute(['path' => 'uploads/holiday.jpg']));
        self::assertStringContainsString('uploads/holiday.jpg is not a Strava export.', $import->getDisplay());
    }
}
