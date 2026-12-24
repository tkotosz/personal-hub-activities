<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\TownsUnavailable;
use Generator;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Exception\PathNotFoundException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;

/**
 * Named borders of a country (its towns, its counties) from a public Overpass API server, as
 * OverpassPeaks. The data is under the ODbL: whoever shows it names "© OpenStreetMap contributors".
 *
 * - **The answer** can have hundreds of megabytes, and a single province tens of them, so it is read as
 *   it comes, one line of a border at a time, and each line is made simpler at once.
 * - **A busy server** is told from a broken answer as in OverpassPeaks. A list cut short has a
 *   `remark` after its borders: TownsUnavailable at the end.
 * - Nothing but the country's code is sent.
 */
final readonly class OverpassBorders
{
    /** How exact a border is that is only drawn: the same for all, so that those of a town and its county meet. */
    public const float SHAPE_METERS = 100.0;
    /** How exact the one is that decides what is inside. */
    public const float OUTLINE_METERS = 10.0;

    /** What is read of the answer, in the order it comes in. */
    private const string ID = '/elements/-/id';
    private const string MEMBER = '/elements/-/members';
    private const string NAME = '/elements/-/tags/name';

    private const int SERVER_SECONDS = 180;
    private const int SERVER_BYTES = 1_073_741_824;
    /** Enough to hold a remark, which is a sentence. */
    private const int END_BYTES = 2000;
    private const array BUSY = [429, 502, 503, 504];
    private const string USER_AGENT = 'personal-hub-activities/1.0';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    /**
     * @param string $marked which of the country's boundary relations, in Overpass's language
     * @return Generator<int, array{id: string, name: string, border: BorderLines}> exact to OUTLINE_METERS
     * @throws TownsUnavailable also in the middle, when the map does not answer with the whole list
     */
    public function of(string $country, string $marked): Generator
    {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new TownsUnavailable(sprintf('"%s" is not a country code.', $country));
        }
        $end = '';
        $id = $name = null;
        $lines = [];
        try {
            $chunks = $this->chunks($country, $marked, $end);
            $items = Items::fromIterable($chunks, [
                'pointer' => [self::ID, self::MEMBER, self::NAME],
                'decoder' => new ExtJsonDecoder(true),
            ]);
            try {
                foreach ($items as $value) {
                    $part = $items->getMatchedJsonPointer();
                    if ($part === self::ID) {
                        $found = self::found($id, $name, $lines);
                        [$id, $name, $lines] = [$value, null, []];
                        if ($found !== null) {
                            yield $found;
                        }
                    } elseif ($part === self::NAME) {
                        $name = $value;
                    } elseif (is_array($value)) {
                        $line = self::line($value);
                        if ($line !== null) {
                            $lines[] = SimplerLine::of($line, self::OUTLINE_METERS);
                        }
                    }
                }
            } catch (PathNotFoundException) {
                // read to its end, and it has no border at all
            }
            $found = self::found($id, $name, $lines);
            if ($found !== null) {
                yield $found;
            }
            // what comes after the borders, up to the last byte
            while ($chunks->valid()) {
                $chunks->next();
            }
        } catch (ExceptionInterface | JsonMachineException $e) {
            throw new TownsUnavailable(sprintf('OpenStreetMap did not give the borders in %s.', $country), $e);
        }
        if (str_contains($end, '"remark"')) {
            throw new TownsUnavailable(sprintf('OpenStreetMap did not give the whole list for %s.', $country));
        }
    }

    /**
     * The answer as it comes.
     *
     * @param string $end filled with its last part, where a `remark` stands
     * @return Generator<int, string>
     */
    private function chunks(string $country, string $marked, string &$end): Generator
    {
        $query = sprintf(
            '[out:json][timeout:%d][maxsize:%d];area["ISO3166-1"="%s"][admin_level=2]->.country;'
            . 'rel(area.country)[boundary=administrative][name]%s;out geom;',
            self::SERVER_SECONDS,
            self::SERVER_BYTES,
            $country,
            $marked,
        );
        $response = $this->http->request('POST', $this->url, [
            'body' => ['data' => $query],
            'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'],
            'timeout' => self::SERVER_SECONDS + 10,
            'buffer' => false,
        ]);
        $status = $response->getStatusCode();
        if ($status !== 200) {
            throw new TownsUnavailable(
                sprintf('OpenStreetMap answered %d for %s.', $status, $country),
                busy: in_array($status, self::BUSY, true),
            );
        }
        foreach ($this->http->stream($response, self::SERVER_SECONDS + 10) as $chunk) {
            $text = $chunk->getContent();
            if ($text !== '') {
                $end = substr($end . $text, -self::END_BYTES);
                yield $text;
            }
        }
    }

    /**
     * @param list<list<array{float, float}>> $lines
     * @return ?array{id: string, name: string, border: BorderLines}
     */
    private static function found(mixed $id, mixed $name, array $lines): ?array
    {
        return is_int($id) && is_string($name)
            ? ['id' => 'relation/' . $id, 'name' => $name, 'border' => new BorderLines($lines)]
            : null;
    }

    /**
     * @param array<mixed> $member
     * @return ?list<array{float, float}> null: not a line of the border, such as the place of the town hall
     */
    private static function line(array $member): ?array
    {
        if (($member['type'] ?? null) !== 'way' || !is_array($member['geometry'] ?? null)) {
            return null;
        }
        $line = [];
        foreach ($member['geometry'] as $place) {
            $latitude = is_array($place) ? $place['lat'] ?? null : null;
            $longitude = is_array($place) ? $place['lon'] ?? null : null;
            if (is_numeric($latitude) && is_numeric($longitude)) {
                $line[] = [(float) $latitude, (float) $longitude];
            }
        }

        return $line;
    }
}
