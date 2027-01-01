<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\ActivityId;
use App\Domain\ActivityName;
use App\Domain\Description;
use App\Domain\GarminActivityId;
use App\Domain\InvalidValue;
use App\Domain\Sport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValuesTest extends TestCase
{
    public function testANameIsTrimmedAndNeverEmptyOrTooLong(): void
    {
        $name = ActivityName::from('  Morning ride  ');
        self::assertInstanceOf(ActivityName::class, $name);
        self::assertSame('Morning ride', $name->asString());
        self::assertSame('REQUIRED', self::invalid(ActivityName::from('   '))->code);
        self::assertInstanceOf(ActivityName::class, ActivityName::from(str_repeat('é', 255)));
        self::assertSame('TOO_LONG', self::invalid(ActivityName::from(str_repeat('é', 256)))->code);
    }

    public function testADescriptionMayBeEmptyButNotTooLong(): void
    {
        self::assertSame('', self::valid(Description::from('  '))->asString());
        self::assertSame('TOO_LONG', self::invalid(Description::from(str_repeat('x', 10_001)))->code);
    }

    /** @return iterable<array{string, bool}> */
    public static function ids(): iterable
    {
        yield 'a UUIDv7' => ['01a26975-4fbd-754c-92e2-b9c344f9c8bd', true];
        yield 'upper case' => ['01A26975-4FBD-754C-92E2-B9C344F9C8BD', true];
        yield 'a UUIDv4' => ['9b2c7c1e-8f3a-4c5e-9d2b-1a2b3c4d5e6f', false];
        yield 'not a UUID' => ['42', false];
    }

    #[DataProvider('ids')]
    public function testAnActivityIdIsAUuidV7(string $id, bool $valid): void
    {
        self::assertSame($valid, ActivityId::from($id) instanceof ActivityId);
    }

    public function testAGarminIdIsAPositiveWholeNumber(): void
    {
        self::assertInstanceOf(GarminActivityId::class, GarminActivityId::from('21034567890'));
        self::assertInstanceOf(InvalidValue::class, GarminActivityId::from('0'));
        self::assertInstanceOf(InvalidValue::class, GarminActivityId::from('-5'));
        self::assertInstanceOf(InvalidValue::class, GarminActivityId::from('12a'));
    }

    public function testASportIsALowerCaseKey(): void
    {
        self::assertSame('trail_running', self::valid(Sport::from('Trail_Running'))->asString());
        self::assertInstanceOf(InvalidValue::class, Sport::from('road biking'));
        self::assertInstanceOf(InvalidValue::class, Sport::from(''));
    }

    public function testEveryOutdoorRideIsCycling(): void
    {
        foreach (['cycling', 'road_biking', 'Gravel_Cycling', 'mountain_biking', 'e_bike_fitness'] as $key) {
            self::assertSame('cycling', self::valid(Sport::from($key))->asString());
        }
        foreach (['virtual_ride', 'indoor_cycling'] as $key) {
            self::assertSame($key, self::valid(Sport::from($key))->asString());
        }
    }

    public function testAVirtualSportBeginsWithOnePrefix(): void
    {
        $virtual = [
            ' Ride' => 'virtual_ride',
            'Run' => 'virtual_run',
            'Stand-up paddling' => 'virtual_stand_up_paddling',
            '' => 'virtual_activity',
            str_repeat('x', 80) => 'virtual_' . str_repeat('x', 56),
        ];
        foreach ($virtual as $kind => $key) {
            self::assertSame($key, Sport::virtual($kind)->asString());
            self::assertTrue(self::valid(Sport::from($key))->isVirtual());
        }
        self::assertFalse(self::valid(Sport::from('indoor_cycling'))->isVirtual());
    }

    private static function invalid(mixed $value): InvalidValue
    {
        self::assertInstanceOf(InvalidValue::class, $value);

        return $value;
    }

    /**
     * @template T of object
     * @param T|InvalidValue $value
     * @return T
     */
    private static function valid(object $value): object
    {
        self::assertNotInstanceOf(InvalidValue::class, $value);

        return $value;
    }
}
