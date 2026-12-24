<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224700001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Towns: their centers, and when an activity came near one; every country is read again for them';
    }

    public function up(Schema $schema): void
    {
        // both null: the map knows no center
        $this->addSql(<<<'SQL'
            ALTER TABLE towns
                ADD center_latitude double precision NULL,
                ADD center_longitude double precision NULL
            SQL);
        // null: it only went inside the border
        $this->addSql('ALTER TABLE town_visits ADD reached_at timestamptz NULL');
        // as before, until the centers are read and the activities checked again
        $this->addSql('UPDATE town_visits SET reached_at = entered_at');
        $this->addSql("UPDATE town_countries SET refreshed_at = refreshed_at - interval '30 days'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE town_visits DROP reached_at');
        $this->addSql('ALTER TABLE towns DROP center_latitude, DROP center_longitude');
    }
}
