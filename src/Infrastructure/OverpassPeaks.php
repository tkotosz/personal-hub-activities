<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\InvalidValue;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\PeakSource;
use App\Domain\PeaksUnavailable;
use App\Domain\Position;
use Safe\Exceptions\JsonException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Safe\json_decode;
use function Safe\preg_match;

/**
 * OpenStreetMap's named peaks and passes, a country at a time, from a public Overpass API server
 * (https://wiki.openstreetmap.org/wiki/Overpass_API/Overpass_QL, read 2026-12-23). Its data is under
 * the ODbL: whoever shows it names "© OpenStreetMap contributors".
 *
 * - **What counts:** nodes with `natural=peak` or `volcano`; passes are `natural=saddle` or
 *   `mountain_pass=yes`. Only with a name.
 * - **A busy server** answers 429, 502, 503 or 504 and asks for another try after a short wait that doubles
 *   each time (PeaksUnavailable with `busy`). It may also give 200 with a `remark` and a list cut short:
 *   PeaksUnavailable too, and the caller asks again much later.
 * - Nothing but the country's code is sent.
 */
final readonly class OverpassPeaks implements PeakSource
{
    private const int SERVER_SECONDS = 90;
    private const array BUSY = [429, 502, 503, 504];
    private const string USER_AGENT = 'personal-hub-activities/1.0';

    public function __construct(private HttpClientInterface $http, private string $url)
    {
    }

    public function peaksOf(string $country): array
    {
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw new PeaksUnavailable(sprintf('"%s" is not a country code.', $country));
        }
        $elements = $this->elements($country);
        $peaks = [];
        foreach ($elements as $element) {
            $peak = is_array($element) ? self::peak($element) : null;
            if ($peak !== null) {
                $peaks[$peak->id] = $peak;
            }
        }
        if ($peaks === []) {
            throw new PeaksUnavailable(sprintf('OpenStreetMap gave no peaks for %s.', $country));
        }

        return array_values($peaks);
    }

    /** @return array<mixed> */
    private function elements(string $country): array
    {
        $query = sprintf(
            '[out:json][timeout:%d];area["ISO3166-1"="%s"][admin_level=2]->.country;('
            . 'node(area.country)[natural=peak][name];node(area.country)[natural=volcano][name];'
            . 'node(area.country)[natural=saddle][name];node(area.country)[mountain_pass=yes][name];);out;',
            self::SERVER_SECONDS,
            $country,
        );
        try {
            $response = $this->http->request('POST', $this->url, [
                'body' => ['data' => $query],
                'headers' => ['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'],
                'timeout' => self::SERVER_SECONDS + 10,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new PeaksUnavailable(
                    sprintf('OpenStreetMap answered %d for %s.', $status, $country),
                    busy: in_array($status, self::BUSY, true),
                );
            }
            $answer = json_decode($response->getContent(), true);
        } catch (ExceptionInterface | JsonException $e) {
            throw new PeaksUnavailable(sprintf('OpenStreetMap did not answer for %s.', $country), $e);
        }
        if (!is_array($answer) || !is_array($answer['elements'] ?? null) || isset($answer['remark'])) {
            throw new PeaksUnavailable(sprintf('OpenStreetMap did not give the whole list for %s.', $country));
        }

        return $answer['elements'];
    }

    /** @param array<mixed> $element */
    private static function peak(array $element): ?Peak
    {
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $id = $element['id'] ?? null;
        $latitude = $element['lat'] ?? null;
        $longitude = $element['lon'] ?? null;
        if (!is_int($id) || !is_string($tags['name'] ?? null) || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }
        $position = Position::from((float) $latitude, (float) $longitude);
        if ($position instanceof InvalidValue) {
            return null;
        }
        $isPeak = in_array($tags['natural'] ?? null, ['peak', 'volcano'], true);
        $peak = Peak::from(
            'node/' . $id,
            $isPeak ? PeakKind::Peak : PeakKind::Pass,
            $tags['name'],
            self::meters($tags['ele'] ?? null),
            $position,
        );

        return $peak instanceof InvalidValue ? null : $peak;
    }

    /** The height as people write it on the map: `437`, `437.6`, `437 m`; anything else is not known. */
    private static function meters(mixed $elevation): ?int
    {
        $written = '/^\s*(-?\d{1,4}(?:[.,]\d{1,2})?)\s*m?\s*$/';
        if (!is_string($elevation) || preg_match($written, $elevation, $match) !== 1) {
            return null;
        }

        return (int) round((float) str_replace(',', '.', $match[1] ?? ''));
    }
}
