<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A lookup for links without a retry time: the copy is not on that target, never looked up there again';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE link_lookups ALTER COLUMN retry_at DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM link_lookups WHERE retry_at IS NULL');
        $this->addSql('ALTER TABLE link_lookups ALTER COLUMN retry_at SET NOT NULL');
    }
}
