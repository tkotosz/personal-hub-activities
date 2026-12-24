<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224400001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Where each activity started and ended';
    }

    public function up(Schema $schema): void
    {
        // degrees; all null when the activity has no positions
        $this->addSql(<<<'SQL'
            CREATE TABLE activity_ends (
                activity_id uuid PRIMARY KEY REFERENCES activities (id) ON DELETE CASCADE,
                start_latitude double precision NULL,
                start_longitude double precision NULL,
                end_latitude double precision NULL,
                end_longitude double precision NULL
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE activity_ends');
    }
}
