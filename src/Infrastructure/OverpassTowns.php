<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\InvalidValue;
use App\Domain\Town;
use App\Domain\TownSource;
use App\Domain\TownsUnavailable;
use Generator;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\preg_match;
use function Safe\preg_replace;

/**
 * OpenStreetMap's towns with their official borders, a country at a time, from a public Overpass API
 * server (as OverpassPeaks). Its data is under the ODbL: whoever shows it names
 * "© OpenStreetMap contributors".
 *
 * - **What counts:** the boundary relations of the places with a local government of their own. How
 *   those are marked differs by country (MARKED); most have `admin_level=8`.
 * - **The answer** can have hundreds of megabytes, so it is read as it comes, one town at a time.
 * - **A busy server** is told from a broken answer as in OverpassPeaks. A list cut short has a
 *   `remark` after its towns: TownsUnavailable at the end.
 * - Nothing but the country's code is sent.
 */
final readonly class OverpassTowns implements TownSource
{
    /** How exact the border is that decides what is inside. */
    private const float OUTLINE_METERS = 10.0;
    /** How exact the one is that is only drawn. */
    private const float SHAPE_METERS = 100.0;

    private const int SERVER_SECONDS = 180;
    private const int SERVER_BYTES = 1_073_741_824;
    /** Enough to hold a remark, which is a sentence. */
    private const int END_BYTES = 2000;
    private const array BUSY = [429, 502, 503, 504];
    private const string USER_AGENT = 'personal-hub-activities/1.0';

    private const string MARKED_MOSTLY = '[admin_level=8]';
    /** The countries that mark their towns in another way (checked against their official numbers, 2026-12-24). */
    private const array MARKED = [
        // the code of the municipality; a city that is a district too has a higher level
        'AT' => '[admin_level~"^[468]$"]["ref:at:gkz"~"^[0-9]{5}$"]',
        'DE' => '["de:amtlicher_gemeindeschluessel"~"^[0-9]{8}$"]',
        // the capital is a county too, at level 4
        'HR' => '[admin_level~"^[467]$"][name~"^(Grad|Općina) | općina$"]',
        'PL' => '[admin_level=7]',
    ];
    /** What some countries write before the name: "Town of …", "Municipality of …". */
    private const string TITLE = '/^(Grad|Općina|gmina) (?=\S)/u';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    /** @return Generator<int, Town> */
    public function townsOf(string $country): Generator
    {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new TownsUnavailable(sprintf('"%s" is not a country code.', $country));
        }
        $count = 0;
        $end = '';
        try {
            $chunks = $this->chunks($country, $end);
            $options = ['pointer' => '/elements', 'decoder' => new ExtJsonDecoder(true)];
            foreach (Items::fromIterable($chunks, $options) as $element) {
                $town = is_array($element) ? self::town($element) : null;
                if ($town !== null) {
                    $count++;
                    yield $town;
                }
            }
            // what comes after the towns, up to the last byte
            while ($chunks->valid()) {
                $chunks->next();
            }
        } catch (ExceptionInterface | JsonMachineException $e) {
            throw new TownsUnavailable(sprintf('OpenStreetMap did not give the towns of %s.', $country), $e);
        }
        if ($count === 0 || str_contains($end, '"remark"')) {
            throw new TownsUnavailable(sprintf('OpenStreetMap did not give the whole list for %s.', $country));
        }
    }

    /**
     * The answer as it comes.
     *
     * @param string $end filled with its last part, where a `remark` stands
     * @return Generator<int, string>
     */
    private function chunks(string $country, string &$end): Generator
    {
        $query = sprintf(
            '[out:json][timeout:%d][maxsize:%d];area["ISO3166-1"="%s"][admin_level=2]->.country;'
            . 'rel(area.country)[boundary=administrative][name]%s;out geom;',
            self::SERVER_SECONDS,
            self::SERVER_BYTES,
            $country,
            self::MARKED[$country] ?? self::MARKED_MOSTLY,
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

    /** @param array<mixed> $element */
    private static function town(array $element): ?Town
    {
        $id = $element['id'] ?? null;
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $name = $tags['name'] ?? null;
        if (!is_int($id) || !is_string($name)) {
            return null;
        }
        $border = new BorderLines(self::lines($element))->simpler(self::OUTLINE_METERS);
        $outline = $border->outline();
        if ($outline === null) {
            return null;
        }
        $town = Town::from(
            'relation/' . $id,
            preg_replace(self::TITLE, '', $name),
            $outline,
            // a very small one can have nothing left when it is made this simple
            $border->simpler(self::SHAPE_METERS)->outline() ?? $outline,
        );

        return $town instanceof InvalidValue ? null : $town;
    }

    /**
     * @param array<mixed> $element
     * @return list<list<array{float, float}>>
     */
    private static function lines(array $element): array
    {
        $lines = [];
        foreach (is_array($element['members'] ?? null) ? $element['members'] : [] as $member) {
            if (!is_array($member) || ($member['type'] ?? null) !== 'way' || !is_array($member['geometry'] ?? null)) {
                continue;
            }
            $line = [];
            foreach ($member['geometry'] as $place) {
                $latitude = is_array($place) ? $place['lat'] ?? null : null;
                $longitude = is_array($place) ? $place['lon'] ?? null : null;
                if (is_numeric($latitude) && is_numeric($longitude)) {
                    $line[] = [(float) $latitude, (float) $longitude];
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }
}
