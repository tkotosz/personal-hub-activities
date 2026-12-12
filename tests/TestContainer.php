<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The application's own container (config/services.yaml as the kernel builds it), in the
 * `memory` environment: the in-memory adapters and the fakes of tests/Fakes in place of
 * PostgreSQL, Garmin and the title targets. Behat makes one for each scenario (behat.php); the
 * port tests use it too. Every call boots a new kernel, so nothing is shared between scenarios.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    public static function create(): ContainerInterface
    {
        return self::of(self::kernel());
    }

    /** The test container of a booted kernel. */
    public static function of(Kernel $kernel): ContainerInterface
    {
        $container = $kernel->getContainer()->get('test.service_container');
        if (!$container instanceof ContainerInterface) {
            throw new RuntimeException('No test container: framework.test must be on.');
        }

        return $container;
    }

    public static function kernel(): Kernel
    {
        $kernel = new Kernel('memory', false);
        $kernel->boot();

        return $kernel;
    }
}
