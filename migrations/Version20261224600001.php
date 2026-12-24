<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224600001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Counties: the borders of the map drawn around the towns';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE county_countries (
                country text PRIMARY KEY,
                refreshed_at timestamptz NOT NULL
            )
            SQL);
        // shape: its border, a list of rings, each latitude, longitude, latitude, …
        $this->addSql(<<<'SQL'
            CREATE TABLE counties (
                id text PRIMARY KEY,
                country text NOT NULL,
                name text NOT NULL,
                shape jsonb NOT NULL
            )
            SQL);
        $this->addSql('CREATE INDEX counties_country ON counties (country)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE counties, county_countries');
    }
}
