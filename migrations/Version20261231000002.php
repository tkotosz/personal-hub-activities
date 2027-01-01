<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'When each activity really ended, with its pauses; every file is read again for it';
    }

    public function up(Schema $schema): void
    {
        // null: the file was not read for it yet
        $this->addSql('ALTER TABLE activity_ends ADD ended_at timestamptz NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity_ends DROP ended_at');
    }
}
