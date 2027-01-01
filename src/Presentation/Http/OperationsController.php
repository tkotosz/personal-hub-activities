<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Application\UnlinkedActivities;
use App\Domain\SyncStatus;
use Artprima\PrometheusMetricsBundle\Metrics\Renderer;
use Doctrine\DBAL\Connection;
use Prometheus\CollectorRegistry;
use Prometheus\Gauge;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

use function Safe\fclose;

/** Contract endpoints for operations: health and Prometheus metrics. */
#[AsController]
final readonly class OperationsController
{
    public function __construct(
        private Connection $db,
        private CollectorRegistry $metrics,
        private Renderer $renderer,
        private SyncStatus $syncStatus,
        private UnlinkedActivities $unlinked,
        private ClockInterface $clock,
        private string $messageBrokerHost,
    ) {
    }

    #[Route('/health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn (): mixed => $this->db->fetchOne('SELECT 1')),
            'message-broker' => $this->check(function (): void {
                // false means the broker does not answer: what this check is for
                // @phpstan-ignore theCodingMachineSafe.function
                $socket = @fsockopen($this->messageBrokerHost, 5672, $errno, $error, 1.0);
                if ($socket === false) {
                    throw new RuntimeException($error);
                }
                fclose($socket);
            }),
        ];
        $ok = !in_array('down', $checks, true);

        return new JsonResponse(['status' => $ok ? 'ok' : 'down', 'checks' => $checks], $ok ? 200 : 503);
    }

    /**
     * Request metrics come from the bundle; the gauges are read at scrape time. For alerts: the
     * hours since the last sync and whether it failed, the pushes owed to Strava and Ride with GPS
     * and how long the oldest of them has waited (a push is sent or dropped within a day, unless
     * the target keeps failing or is not connected), and per target the activities over a day old
     * it takes that have no link there (Garmin uploads within minutes: a rise means a link or an
     * upload is missing), and the size of the routes on the owner's site, which every visitor loads.
     */
    #[Route('/metrics', methods: ['GET'])]
    public function metrics(): Response
    {
        $now = $this->clock->now();
        $this->gauge('activities', 'Activities kept.')
            ->set($this->count('SELECT count(*) FROM activities'));
        $this->gauge('title_pushes_pending', 'Name changes not yet sent to Strava or Ride with GPS.')
            ->set($this->count('SELECT count(*) FROM title_pushes'));
        $this->gauge('title_pushes_oldest_hours', 'Hours the oldest name change not yet sent has waited (0: none).')
            ->set($this->number(
                'SELECT coalesce(extract(epoch FROM now() - min(owed_at)) / 3600, 0) FROM title_pushes',
            ));
        $unlinked = $this->metrics->getOrRegisterGauge(
            'activities',
            'unlinked',
            'Activities over a day old that a target takes but have no link there.',
            ['target'],
        );
        foreach ($this->unlinked->countsStartedBefore($now->modify('-1 day')) as $target => $count) {
            $unlinked->set($count, [$target]);
        }
        $last = $this->syncStatus->last();
        if ($last !== null) {
            $this->gauge('last_sync_age_hours', 'Hours since the last Garmin sync.')
                ->set(round(($now->getTimestamp() - $last['at']->getTimestamp()) / 3600, 2));
            $this->gauge('last_sync_failed', '1 when the last Garmin sync stopped with an error.')
                ->set($last['error'] === null ? 0 : 1);
        }
        $this->gauge('site_routes_bytes', "The size of the routes on the owner's site, uncompressed (0: not shown).")
            ->set($this->count('SELECT coalesce(octet_length(lines::text), 0) FROM site_routes'));
        $this->gauge('outbox_pending', 'Events not yet sent to the message broker.')
            ->set($this->count(
                "SELECT count(*) FROM messenger_messages WHERE queue_name = 'outbox' AND delivered_at IS NULL",
            ));
        $this->gauge('failed_messages', 'Messages that failed and wait for a retry by hand.')
            ->set($this->count("SELECT count(*) FROM messenger_messages WHERE queue_name = 'failed'"));

        return $this->renderer->renderResponse();
    }

    private function gauge(string $name, string $help): Gauge
    {
        return $this->metrics->getOrRegisterGauge('activities', $name, $help);
    }

    private function count(string $sql): int
    {
        $count = $this->db->fetchOne($sql);

        return is_int($count) || is_string($count) ? (int) $count : 0;
    }

    private function number(string $sql): float
    {
        $number = $this->db->fetchOne($sql);

        return is_numeric($number) ? round((float) $number, 2) : 0.0;
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable) {
            return 'down';
        }
    }
}
