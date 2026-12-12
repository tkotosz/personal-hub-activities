<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Infrastructure\DbalSettings;
use App\Infrastructure\InMemorySettings;
use App\Infrastructure\Settings;
use App\Tests\TestDatabase;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    /** @return iterable<string, array{Closure(): Settings}> */
    public static function settings(): iterable
    {
        yield 'in memory' => [static fn (): Settings => new InMemorySettings()];
        yield 'PostgreSQL' => [static fn (): Settings => new DbalSettings(TestDatabase::emptied())];
    }

    /** @param Closure(): Settings $make */
    #[DataProvider('settings')]
    public function testKeepsReplacesAndForgets(Closure $make): void
    {
        $settings = $make();
        self::assertNull($settings->get('a'));
        $settings->set('a', 'one');
        $settings->set('a', 'two');
        self::assertSame('two', $settings->get('a'));
        $settings->set('a', null);
        self::assertNull($settings->get('a'));
    }
}
