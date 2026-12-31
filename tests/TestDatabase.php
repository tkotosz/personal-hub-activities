<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use RuntimeException;

/**
 * The test database (compose.test.yaml), migrated by `make test`; emptied before each test that
 * uses it.
 */
final class TestDatabase
{
    private static ?Connection $connection = null;

    private function __construct()
    {
    }

    public static function emptied(): Connection
    {
        $db = self::connection();
        $db->executeStatement(
            'TRUNCATE activities, title_pushes, settings, messenger_messages, peaks, country_peaks,'
            . ' peak_countries, towns,'
            . ' town_countries CASCADE',
        );
        // its one row is always there: as after the migrations
        $db->executeStatement(
            'UPDATE site_routes SET is_shown = false, lines = NULL, route_count = 0, renewed_at = NULL',
        );

        return $db;
    }

    public static function connection(): Connection
    {
        return self::$connection ??= self::another();
    }

    /** One more connection, for what two do at the same time. */
    public static function another(): Connection
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            throw new RuntimeException('DATABASE_URL is not set: run the tests with `make test`.');
        }

        return DriverManager::getConnection(new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url));
    }
}
