<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Infrastructure\EncryptedGarminKey;
use App\Infrastructure\InMemorySettings;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EncryptedGarminKeyTest extends TestCase
{
    public function testKeepsTheKeyEncrypted(): void
    {
        $settings = new InMemorySettings();
        $key = new EncryptedGarminKey($settings, 'app secret');
        $key->set('my-garmin-key', new DateTimeImmutable('2027-12-12T00:00:00Z'));

        self::assertSame('my-garmin-key', $key->current());
        self::assertSame('2027-12-12', $key->expiresAt()?->format('Y-m-d'));
        self::assertStringNotContainsString('my-garmin-key', (string) $settings->get('garmin.key'));
        self::assertSame('my-garmin-key', new EncryptedGarminKey($settings, 'app secret')->current());
    }

    public function testAnotherAppSecretCannotReadIt(): void
    {
        $settings = new InMemorySettings();
        new EncryptedGarminKey($settings, 'one')->set('my-garmin-key', null);
        $this->expectException(RuntimeException::class);
        new EncryptedGarminKey($settings, 'two')->current();
    }

    public function testNoKeyIsNull(): void
    {
        self::assertNull(new EncryptedGarminKey(new InMemorySettings(), 's')->current());
    }
}
