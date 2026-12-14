<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ride with GPS trips are matched from the whole trip list, not looked up one by one:'
            . ' its link lookups go';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE FROM link_lookups WHERE target = 'ridewithgps'");
    }

    public function down(Schema $schema): void
    {
        // The lookups that found nothing are not brought back: the next lookups would find the same.
    }
}
