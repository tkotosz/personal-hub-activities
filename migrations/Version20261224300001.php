<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224300001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The sky is looked up once more: light rain counts now, in the hour of the activity';
    }

    public function up(Schema $schema): void
    {
        // they keep what is known until the answer is there
        $this->addSql('UPDATE activity_weather SET retry_at = now() WHERE temperature IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }
}
