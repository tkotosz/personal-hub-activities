<?php

declare(strict_types=1);

namespace App\Tests\Ports\Worker;

use App\Application\Jobs\PushTitlesRequested;
use App\Application\Jobs\SyncRequested;
use App\Infrastructure\InMemoryActivities;
use App\Presentation\Worker\Jobs;
use App\Tests\Fakes\FakeGarmin;
use App\Tests\Fakes\FrozenClock;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** The worker's way in: which jobs follow a job. */
final class JobsTest extends TestCase
{
    private ContainerInterface $container;

    protected function setUp(): void
    {
        $container = TestContainer::kernel()->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $this->container = $container;
        $this->service(FrozenClock::class)->setTo(new DateTimeImmutable('2026-12-12T12:00:00Z'));
        $this->service(InMemoryActivities::class)
            ->add(TestActivity::fromGarmin('101', '2026-12-12T08:00:00Z', 'Lake loop'));
    }

    public function testASyncThatFoundANewNameSendsItAtOnce(): void
    {
        $this->service(FakeGarmin::class)
            ->has(TestActivity::listed('101', '2026-12-12T08:00:00Z', 'Windy lake loop'));

        $this->service(Jobs::class)->sync(new SyncRequested());

        self::assertSame([PushTitlesRequested::class], $this->queued());
    }

    public function testASyncThatFoundNothingNewSendsNothing(): void
    {
        $this->service(FakeGarmin::class)->has(TestActivity::listed('101', '2026-12-12T08:00:00Z', 'Lake loop'));

        $this->service(Jobs::class)->sync(new SyncRequested());

        self::assertSame([], $this->queued());
    }

    /** @return list<class-string> the jobs waiting for the worker */
    private function queued(): array
    {
        $jobs = $this->container->get('messenger.transport.jobs');
        self::assertInstanceOf(InMemoryTransport::class, $jobs);

        return array_map(static fn (Envelope $e): string => $e->getMessage()::class, array_values($jobs->getSent()));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function service(string $class): object
    {
        $service = $this->container->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
