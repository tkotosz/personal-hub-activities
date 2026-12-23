<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "The weather each activity had, and the hub's own lines last sent to Strava";
    }

    public function up(Schema $schema): void
    {
        // °C and meters per second; all null when none is known. retry_at: the source failed, ask again then.
        $this->addSql(<<<'SQL'
            CREATE TABLE activity_weather (
                activity_id uuid PRIMARY KEY REFERENCES activities (id) ON DELETE CASCADE,
                looked_up_at timestamptz NOT NULL,
                retry_at timestamptz NULL,
                temperature double precision NULL,
                lowest double precision NULL,
                highest double precision NULL,
                feels_like double precision NULL,
                wind double precision NULL,
                gusts double precision NULL,
                wind_direction integer NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE sent_lines (
                activity_id uuid PRIMARY KEY REFERENCES activities (id) ON DELETE CASCADE,
                lines text NOT NULL,
                sent_at timestamptz NOT NULL
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sent_lines, activity_weather');
    }
}
