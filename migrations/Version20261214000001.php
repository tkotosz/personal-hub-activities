<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The Garmin key and the Strava and Ride with GPS tokens are kept by the connections service now: '
            . 'the encrypted copies go';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "DELETE FROM settings WHERE key IN "
            . "('garmin.key', 'garmin.key_expires_at', 'strava.tokens', 'ridewithgps.tokens')",
        );
    }

    public function down(Schema $schema): void
    {
        // Nothing to bring back: the secrets are with connections.
    }
}
