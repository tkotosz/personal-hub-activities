<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224200001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The sky each activity had, looked up once more for those that have their weather';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity_weather ADD sky varchar(20) NULL, ADD daylight boolean NULL');
        // due again; they keep what is known until the answer is there
        $this->addSql('UPDATE activity_weather SET retry_at = now() WHERE temperature IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity_weather DROP sky, DROP daylight');
    }
}
