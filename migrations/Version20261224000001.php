<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Summits: the peaks of the map, which activities were checked, and the summits they reached';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE peak_countries (
                country text PRIMARY KEY,
                peaks integer NOT NULL,
                refreshed_at timestamptz NOT NULL
            )
            SQL);
        // changed_at: when it was added or moved; seen_at: when the map last had it; gone_at: when it no
        // longer did.
        $this->addSql(<<<'SQL'
            CREATE TABLE peaks (
                id text PRIMARY KEY,
                country text NOT NULL,
                kind text NOT NULL CHECK (kind IN ('peak', 'pass')),
                name text NOT NULL,
                elevation_meters integer NULL,
                latitude double precision NOT NULL,
                longitude double precision NOT NULL,
                changed_at timestamptz NOT NULL,
                seen_at timestamptz NOT NULL,
                gone_at timestamptz NULL
            )
            SQL);
        $this->addSql('CREATE INDEX peaks_position ON peaks (latitude, longitude)');
        $this->addSql('CREATE INDEX peaks_country ON peaks (country)');
        // The area the activity was in; empty when it has no positions.
        $this->addSql(<<<'SQL'
            CREATE TABLE summit_checks (
                activity_id uuid PRIMARY KEY REFERENCES activities (id) ON DELETE CASCADE,
                checked_at timestamptz NOT NULL,
                south double precision NULL,
                north double precision NULL,
                west double precision NULL,
                east double precision NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE summit_visits (
                activity_id uuid NOT NULL REFERENCES activities (id) ON DELETE CASCADE,
                peak_id text NOT NULL REFERENCES peaks (id),
                reached_at timestamptz NOT NULL,
                distance_meters double precision NOT NULL,
                PRIMARY KEY (activity_id, peak_id)
            )
            SQL);
        $this->addSql('CREATE INDEX summit_visits_peak ON summit_visits (peak_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE summit_visits, summit_checks, peaks, peak_countries');
    }
}
