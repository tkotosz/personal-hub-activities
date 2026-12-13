<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "The activities' ids on Strava and Ride with GPS (for links, and renames without a search)";
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE external_ids (
                activity_id uuid NOT NULL REFERENCES activities (id) ON DELETE CASCADE,
                target text NOT NULL,
                external_id text NOT NULL,
                PRIMARY KEY (activity_id, target)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE external_ids');
    }
}
