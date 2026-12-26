<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Towns are no longer drawn here: their simpler borders and the counties around them go';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE counties, county_countries');
        $this->addSql('ALTER TABLE towns DROP shape');
    }

    public function down(Schema $schema): void
    {
        // both come from the map: the exact border until the next reading, the counties with it
        $this->addSql('ALTER TABLE towns ADD shape jsonb NULL');
        $this->addSql('UPDATE towns SET shape = outline');
        $this->addSql('ALTER TABLE towns ALTER shape SET NOT NULL');
        $this->addSql('CREATE TABLE county_countries (country text PRIMARY KEY, refreshed_at timestamptz NOT NULL)');
        $this->addSql(
            'CREATE TABLE counties'
            . ' (id text PRIMARY KEY, country text NOT NULL, name text NOT NULL, shape jsonb NOT NULL)',
        );
        $this->addSql('CREATE INDEX counties_country ON counties (country)');
    }
}
