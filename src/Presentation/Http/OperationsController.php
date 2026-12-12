<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Domain\GarminKey;
use App\Domain\SyncStatus;
use Artprima\PrometheusMetricsBundle\Metrics\Renderer;
use Doctrine\DBAL\Connection;
use Prometheus\CollectorRegistry;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/** Contract endpoints for operations: health and Prometheus metrics. */
#[AsController]
final readonly class OperationsController
{
    public function __construct(
        private Connection $db,
        private CollectorRegistry $metrics,
        private Renderer $renderer,
        private GarminKey $garminKey,
        private SyncStatus $syncStatus,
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
     * Garmin key's days left, the hours since the last sync and whether it failed, the pushes
     * owed to Strava and Ride with GPS.
     */
    #[Route('/metrics', methods: ['GET'])]
    public function metrics(): Response
    {
        $now = $this->clock->now();
        $this->metrics->getOrRegisterGauge('activities', 'activities', 'Activities kept.')
            ->set((int) $this->db->fetchOne('SELECT count(*) FROM activities'));
        $this->metrics->getOrRegisterGauge('activities', 'title_pushes_pending', 'Name changes not yet sent to Strava or Ride with GPS.')
            ->set((int) $this->db->fetchOne('SELECT count(*) FROM title_pushes'));
        $expires = $this->garminKey->expiresAt();
        if ($expires !== null) {
            $this->metrics->getOrRegisterGauge('activities', 'garmin_key_days_left', 'Days until the Garmin Personal API key expires.')
                ->set(round(($expires->getTimestamp() - $now->getTimestamp()) / 86400, 1));
        }
        $last = $this->syncStatus->last();
        if ($last !== null) {
            $this->metrics->getOrRegisterGauge('activities', 'last_sync_age_hours', 'Hours since the last Garmin sync.')
                ->set(round(($now->getTimestamp() - $last['at']->getTimestamp()) / 3600, 2));
            $this->metrics->getOrRegisterGauge('activities', 'last_sync_failed', '1 when the last Garmin sync stopped with an error.')
                ->set($last['error'] === null ? 0 : 1);
        }
        $this->metrics->getOrRegisterGauge('activities', 'outbox_pending', 'Events not yet sent to the message broker.')
            ->set((int) $this->db->fetchOne("SELECT count(*) FROM messenger_messages WHERE queue_name = 'outbox' AND delivered_at IS NULL"));
        $this->metrics->getOrRegisterGauge('activities', 'failed_messages', 'Messages that failed and wait for a retry by hand.')
            ->set((int) $this->db->fetchOne("SELECT count(*) FROM messenger_messages WHERE queue_name = 'failed'"));

        return $this->renderer->renderResponse();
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
