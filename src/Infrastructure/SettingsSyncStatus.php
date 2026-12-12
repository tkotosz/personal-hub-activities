<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\SyncStatus;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use JsonException;
use RuntimeException;

final readonly class SettingsSyncStatus implements SyncStatus
{
    private const string KEY = 'sync.last';

    public function __construct(private Settings $settings)
    {
    }

    public function record(DateTimeImmutable $at, int $added, int $updated, ?string $error): void
    {
        $this->settings->set(self::KEY, json_encode([
            'at' => $at->format(DateTimeInterface::ATOM),
            'added' => $added,
            'updated' => $updated,
            'error' => $error,
        ], JSON_THROW_ON_ERROR));
    }

    public function last(): ?array
    {
        $value = $this->settings->get(self::KEY);
        if ($value === null) {
            return null;
        }
        try {
            $last = json_decode($value, true, 4, JSON_THROW_ON_ERROR);
            if (!is_array($last) || !is_string($last['at'] ?? null)) {
                throw new RuntimeException('The last sync status is damaged.');
            }

            return [
                'at' => new DateTimeImmutable($last['at']),
                'added' => is_int($last['added'] ?? null) ? $last['added'] : 0,
                'updated' => is_int($last['updated'] ?? null) ? $last['updated'] : 0,
                'error' => is_string($last['error'] ?? null) ? $last['error'] : null,
            ];
        } catch (JsonException | Exception $e) {
            throw new RuntimeException('The last sync status is damaged.', 0, $e);
        }
    }
}
