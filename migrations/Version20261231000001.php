<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "The routes on the owner's site, off at first, and the activities kept off it";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activities ADD is_off_site boolean NOT NULL DEFAULT false');
        // One row, always there: it is what the changes of the switch and of the routes wait for each
        // other on. The check holds that there are routes only while they are shown.
        $this->addSql(<<<'SQL'
            CREATE TABLE site_routes (
                only_row boolean PRIMARY KEY DEFAULT true CHECK (only_row),
                is_shown boolean NOT NULL DEFAULT false,
                lines jsonb NULL,
                route_count integer NOT NULL DEFAULT 0,
                renewed_at timestamptz NULL,
                CHECK (is_shown = (lines IS NOT NULL)),
                CHECK (is_shown OR (route_count = 0 AND renewed_at IS NULL))
            )
            SQL);
        $this->addSql('INSERT INTO site_routes DEFAULT VALUES');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE site_routes');
        $this->addSql('ALTER TABLE activities DROP is_off_site');
    }
}
