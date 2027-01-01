<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'What was found for virtual activities goes: their summits, towns and weather';
    }

    public function up(Schema $schema): void
    {
        // only `virtual_ride` was left out until now, not the others
        foreach (['summit_visits', 'summit_checks', 'town_visits', 'town_checks', 'activity_weather'] as $table) {
            $this->addSql(
                "DELETE FROM $table USING activities a WHERE a.id = activity_id AND starts_with(a.sport, 'virtual_')",
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }
}
