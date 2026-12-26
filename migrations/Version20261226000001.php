<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The route of each activity, beside where it started and ended; every file is read again for it';
    }

    public function up(Schema $schema): void
    {
        // a list of encoded lines, empty without positions; null: the file was not read for it yet
        $this->addSql('ALTER TABLE activity_ends ADD route jsonb NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity_ends DROP route');
    }
}
