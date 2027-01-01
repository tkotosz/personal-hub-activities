<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Domain\EncodedLine;
use App\Domain\SiteLines;
use App\Domain\SiteRoutes;
use App\Infrastructure\InMemoryActivities;
use App\Kernel;
use App\Presentation\Http\PublicSchema;
use App\Tests\TestActivity;
use App\Tests\TestContainer;
use DateTimeImmutable;
use GraphQL\Type\Definition\ObjectType;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

use function Safe\json_decode;
use function Safe\json_encode;

/** The public way in: what anyone can ask, and that it is only this. */
final class PublicGraphQLTest extends TestCase
{
    private Kernel $kernel;
    private ContainerInterface $container;

    protected function setUp(): void
    {
        $this->kernel = TestContainer::kernel();
        $this->container = TestContainer::of($this->kernel);
    }

    /** A new field is public for good: it is added here on purpose, or not at all. */
    public function testHasExactlyTheseFields(): void
    {
        $schema = $this->service(PublicSchema::class)->public()->schema();
        $fields = [];
        foreach ($schema->getTypeMap() as $name => $type) {
            if ($type instanceof ObjectType && !str_starts_with($name, '_')) {
                foreach ($type->getFields() as $field) {
                    $fields[] = $name . '.' . $field->name . ': ' . $field->getType()->toString();
                }
            }
        }
        sort($fields);

        self::assertSame([
            'PublicRoutes.lines: [String!]!',
            'Query._service: _Service!',
            'Query.publicRoutes: PublicRoutes',
        ], $fields);
        self::assertNull($schema->getMutationType());
    }

    public function testGivesNothingWhileTheRoutesAreNotShown(): void
    {
        $this->service(InMemoryActivities::class)
            ->add(TestActivity::fromGarmin('1', '2026-12-01T08:00:00Z', 'Lantern Way'));

        self::assertSame(['data' => ['publicRoutes' => null]], $this->query('{ publicRoutes { lines } }'));
    }

    public function testGivesTheStoredLinesAsTheyAre(): void
    {
        // not made from any activity: nothing is looked up or computed
        $lines = [EncodedLine::of([[10.0, 20.0], [10.01, 20.0]], SiteLines::DECIMALS), '\\{}`~'];
        $routes = $this->service(SiteRoutes::class);
        $routes->show();
        $routes->write(new SiteLines($lines, 1), new DateTimeImmutable('2026-12-02T02:30:00Z'));

        self::assertSame(
            ['data' => ['publicRoutes' => ['lines' => $lines]]],
            $this->query('{ publicRoutes { lines } }'),
        );
    }

    public function testKnowsNothingOfTheActivities(): void
    {
        foreach (['{ activities { totalCount } }', '{ siteRoutes { isShown } }'] as $query) {
            self::assertArrayNotHasKey('data', $this->query($query));
        }
        self::assertArrayNotHasKey('data', $this->query('mutation { showSiteRoutes(isShown: true) { __typename } }'));
    }

    public function testRefusesABodyWithoutAQuery(): void
    {
        $response = $this->kernel->handle(Request::create('/graphql/public', 'POST', content: '{}'));
        self::assertSame(400, $response->getStatusCode());
    }

    /** @return array<mixed> */
    private function query(string $query): array
    {
        $response = $this->kernel->handle(Request::create(
            '/graphql/public',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['query' => $query]),
        ));
        self::assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true);
        self::assertIsArray($body);

        return $body;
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
