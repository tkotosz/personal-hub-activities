<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lookups for links that found no copy on Strava or Ride with GPS, and when to try again';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE link_lookups (
                activity_id uuid NOT NULL REFERENCES activities (id) ON DELETE CASCADE,
                target text NOT NULL,
                retry_at timestamptz NOT NULL,
                PRIMARY KEY (activity_id, target)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE link_lookups');
    }
}
