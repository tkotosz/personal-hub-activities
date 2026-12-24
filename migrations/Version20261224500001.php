<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224500001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Towns: the towns of the map with their borders, which activities were checked, and the towns they went'
            . ' through';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE town_countries (
                country text PRIMARY KEY,
                towns integer NOT NULL,
                refreshed_at timestamptz NOT NULL
            )
            SQL);
        // south to east: the area around it; outline: its border, a list of rings, each latitude,
        // longitude, latitude, …; shape: the same with fewer corners, to draw it. changed_at: when it was
        // added or its border changed; seen_at: when the map last had it; gone_at: when it no longer did.
        $this->addSql(<<<'SQL'
            CREATE TABLE towns (
                id text PRIMARY KEY,
                country text NOT NULL,
                name text NOT NULL,
                south double precision NOT NULL,
                north double precision NOT NULL,
                west double precision NOT NULL,
                east double precision NOT NULL,
                outline jsonb NOT NULL,
                shape jsonb NOT NULL,
                changed_at timestamptz NOT NULL,
                seen_at timestamptz NOT NULL,
                gone_at timestamptz NULL
            )
            SQL);
        $this->addSql('CREATE INDEX towns_area ON towns (south, north, west, east)');
        $this->addSql('CREATE INDEX towns_country ON towns (country)');
        // The area the activity was in; empty when it has no positions.
        $this->addSql(<<<'SQL'
            CREATE TABLE town_checks (
                activity_id uuid PRIMARY KEY REFERENCES activities (id) ON DELETE CASCADE,
                checked_at timestamptz NOT NULL,
                south double precision NULL,
                north double precision NULL,
                west double precision NULL,
                east double precision NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE town_visits (
                activity_id uuid NOT NULL REFERENCES activities (id) ON DELETE CASCADE,
                town_id text NOT NULL REFERENCES towns (id),
                entered_at timestamptz NOT NULL,
                PRIMARY KEY (activity_id, town_id)
            )
            SQL);
        $this->addSql('CREATE INDEX town_visits_town ON town_visits (town_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE town_visits, town_checks, towns, town_countries');
    }
}
