<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Activities: every ride outdoors is cycling, not one sport for each kind of bike';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE activities SET sport = 'cycling'
            WHERE sport IN (
                'road_biking', 'mountain_biking', 'gravel_cycling', 'cyclocross', 'downhill_biking',
                'recumbent_cycling', 'e_bike_fitness', 'e_bike_mountain'
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        // which kind of ride each one was is not kept
        $this->throwIrreversibleMigrationException();
    }
}
