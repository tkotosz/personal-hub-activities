<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Activities, the title pushes owed, settings, and the Messenger tables (outbox, jobs, failed)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE activities (
                id uuid PRIMARY KEY,
                source text NOT NULL CHECK (source IN ('garmin', 'strava-export')),
                garmin_id text NULL UNIQUE,
                sport text NOT NULL,
                started_at timestamptz NOT NULL,
                duration_seconds integer NOT NULL,
                distance_meters double precision NOT NULL,
                elevation_gain_meters double precision NULL,
                name text NOT NULL,
                description text NOT NULL,
                garmin_name text NULL,
                garmin_description text NULL,
                file_path text NULL,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL
            )
            SQL);
        $this->addSql('CREATE INDEX activities_started_at ON activities (started_at)');
        $this->addSql(<<<'SQL'
            CREATE TABLE title_pushes (
                activity_id uuid NOT NULL REFERENCES activities (id) ON DELETE CASCADE,
                target text NOT NULL,
                attempts integer NOT NULL,
                next_attempt_at timestamptz NULL,
                last_error text NULL,
                owed_at timestamptz NOT NULL,
                PRIMARY KEY (activity_id, target)
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE settings (
                key text PRIMARY KEY,
                value text NOT NULL,
                updated_at timestamptz NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id bigserial PRIMARY KEY,
                body text NOT NULL,
                headers text NOT NULL,
                queue_name varchar(190) NOT NULL,
                created_at timestamp(0) NOT NULL,
                available_at timestamp(0) NOT NULL,
                delivered_at timestamp(0) NULL
            )
            SQL);
        $this->addSql(
            'CREATE INDEX messenger_messages_queue ON messenger_messages (queue_name, available_at, delivered_at, id)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql('DROP TABLE settings');
        $this->addSql('DROP TABLE title_pushes');
        $this->addSql('DROP TABLE activities');
    }
}
