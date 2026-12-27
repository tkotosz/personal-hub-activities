<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227100001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A peak on a border belongs to every country that has it';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE country_peaks (
                country text NOT NULL,
                peak_id text NOT NULL REFERENCES peaks (id),
                PRIMARY KEY (country, peak_id)
            )
            SQL);
        $this->addSql('CREATE INDEX country_peaks_peak ON country_peaks (peak_id)');
        $this->addSql(
            'INSERT INTO country_peaks (country, peak_id) SELECT country, id FROM peaks WHERE gone_at IS NULL',
        );
        // The countries that lost some to a neighbor read later are read again by the next run.
        $this->addSql(
            "UPDATE peak_countries c SET refreshed_at = '2000-01-01T00:00:00Z'"
            . ' WHERE c.peaks <> (SELECT count(*) FROM country_peaks p WHERE p.country = c.country)',
        );
        $this->addSql('ALTER TABLE peaks DROP country');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE peaks ADD country text NOT NULL DEFAULT ''");
        $this->addSql(
            'UPDATE peaks SET country = c.country'
            . ' FROM (SELECT peak_id, max(country) AS country FROM country_peaks GROUP BY peak_id) c'
            . ' WHERE c.peak_id = peaks.id',
        );
        $this->addSql('ALTER TABLE peaks ALTER country DROP DEFAULT');
        $this->addSql('CREATE INDEX peaks_country ON peaks (country)');
        $this->addSql('DROP TABLE country_peaks');
    }
}
