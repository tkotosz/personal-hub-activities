<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Domain\GarminKey;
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

    public function testTheKeyIsReadFromStandardInput(): void
    {
        $kernel = TestContainer::kernel();
        $command = new CommandTester(new Application($kernel)->find('activities:set-garmin-key'));
        $command->setInputs(['the-key']);
        self::assertSame(0, $command->execute(['--expires-at' => '2027-12-12']));
        $key = TestContainer::of($kernel)->get(GarminKey::class);
        self::assertInstanceOf(GarminKey::class, $key);
        self::assertSame('the-key', $key->current());
        self::assertStringNotContainsString('the-key', $command->getDisplay());

        $command->setInputs(['']);
        self::assertSame(1, $command->execute([]));
        $command->setInputs(['the-key']);
        self::assertSame(2, $command->execute(['--expires-at' => 'not a date']));
    }

    public function testImportFailsOnWhatIsNotAnExport(): void
    {
        $import = new CommandTester(new Application(TestContainer::kernel())->find('activities:import-strava-export'));
        self::assertSame(1, $import->execute(['path' => 'uploads/holiday.jpg']));
        self::assertStringContainsString('uploads/holiday.jpg is not a Strava export.', $import->getDisplay());
    }

    public function testConnectingStravaPrintsWhereToApproveAndRefusesAnotherRequestsAnswer(): void
    {
        $connect = new CommandTester(new Application(TestContainer::kernel())->find('activities:connect-strava'));
        $connect->setInputs([
            'http://localhost/strava-callback?state=not-this-one&code=c&scope=read,activity:write,activity:read_all',
        ]);

        self::assertSame(1, $connect->execute([]));
        self::assertStringContainsString(
            'https://strava.test/authorize?redirect_uri=http%3A%2F%2Flocalhost%2Fstrava-callback',
            $connect->getDisplay(),
        );
        self::assertStringContainsString('That address is not the answer to this request', $connect->getDisplay());
    }
}
