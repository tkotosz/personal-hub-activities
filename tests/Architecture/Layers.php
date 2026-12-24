<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use BackedEnum;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DOMElement;
use DOMNode;
use Exception;
use Generator;
use JsonException;
use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;
use RuntimeException;
use SensitiveParameter;
use Throwable;
use UnitEnum;
use XMLReader;
use ZipArchive;

/**
 * The layers keep to themselves. The domain, the application and the adapters may use only what
 * is listed for them (anything else fails): dependencies point inward, and no way in (HTTP, the
 * console, the worker) is among them. The ways in know nothing of each other.
 */
final class Layers
{
    public function testTheDomainUsesOnlyItself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->canOnly()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Domain'), ...self::php())
            ->because('the domain is what the other layers build on');
    }

    public function testTheApplicationUsesOnlyTheDomain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Application'))
            ->canOnly()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Domain'), Selector::inNamespace('App\Application'), ...self::php())
            ->because('a use case takes a command and gives a domain result; the container picks the adapters');
    }

    public function testTheAdaptersUseOnlyTheDomainAndWhatTheyAdapt(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Infrastructure'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Infrastructure'),
                // the read models of the use cases that only read: the interfaces and what they give
                Selector::classname('/^App\\\\Application\\\\\w+\\\\ReadModel\\\\/', true),
                Selector::inNamespace('Doctrine\DBAL'),
                Selector::inNamespace('League\Flysystem'),
                // the hub's files, through Flysystem (tkotosz/personal-hub-flysystem)
                Selector::inNamespace('Tkotosz\PersonalHubFlysystem'),
                Selector::inNamespace('Symfony\Contracts\HttpClient'),
                // a long JSON answer, read as it comes
                Selector::inNamespace('JsonMachine'),
                Selector::classname('Symfony\Component\Uid\UuidV7'),
                Selector::classname('Psr\Clock\ClockInterface'),
                Selector::classname('Psr\Log\LoggerInterface'),
                Selector::inNamespace('Tkotosz\CloudEventsOutbox'),
                Selector::inNamespace('PersonalHub\Sdk\Correlation'),
                // the outside credentials, from the platform's connections service
                Selector::inNamespace('PersonalHub\Sdk\Connections'),
                Selector::classname(ZipArchive::class),
                // GPX and TCX files: streamed, each point expanded into a DOM element
                Selector::classname(XMLReader::class),
                Selector::classname(DOMElement::class),
                Selector::classname(DOMNode::class),
                Selector::classname(Generator::class),
                // Safe's exceptions, caught and turned into what the interface promises
                Selector::inNamespace('Safe\Exceptions'),
                Selector::classname(JsonException::class),
                Selector::classname(SensitiveParameter::class),
                ...self::php(),
            )
            ->because('an adapter implements a domain interface with one technology');
    }

    public function testTheWaysInDoNotUseEachOther(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Http'))
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Presentation\Cli'), Selector::inNamespace('App\Presentation\Worker'))
            ->because('each way in stands alone');
    }

    public function testTheConsoleDoesNotUseTheOtherWaysIn(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Cli'))
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Presentation\Http'), Selector::inNamespace('App\Presentation\Worker'))
            ->because('each way in stands alone');
    }

    public function testTheWorkerDoesNotUseTheOtherWaysIn(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Worker'))
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Presentation\Http'), Selector::inNamespace('App\Presentation\Cli'))
            ->because('each way in stands alone');
    }

    /** @return list<SelectorInterface> PHP's own classes every layer may use */
    private static function php(): array
    {
        return [
            Selector::classname(BackedEnum::class),
            Selector::classname(UnitEnum::class),
            Selector::classname(DateTimeImmutable::class),
            Selector::classname(DateTimeInterface::class),
            Selector::classname(DateTimeZone::class),
            Selector::classname(DateInterval::class),
            Selector::classname(RuntimeException::class),
            Selector::classname(Exception::class),
            Selector::classname(Throwable::class),
        ];
    }
}
