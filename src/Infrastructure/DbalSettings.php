<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Doctrine\DBAL\Connection;

/** Small values the service keeps (table `settings`): the encrypted Garmin key, the last sync. */
final readonly class DbalSettings implements Settings
{
    public function __construct(private Connection $db)
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->db->fetchOne('SELECT value FROM settings WHERE key = ?', [$key]);

        return is_string($value) ? $value : null;
    }

    public function set(string $key, ?string $value): void
    {
        if ($value === null) {
            $this->db->executeStatement('DELETE FROM settings WHERE key = ?', [$key]);

            return;
        }
        $this->db->executeStatement(
            'INSERT INTO settings (key, value, updated_at) VALUES (?, ?, now())'
            . ' ON CONFLICT (key) DO UPDATE SET value = excluded.value, updated_at = now()',
            [$key, $value],
        );
    }
}
