<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The summits are looked for once more: up to 100 meters away count now, at the height of the summit';
    }

    public function up(Schema $schema): void
    {
        // Before every change of a peak, so all are due. The checks stay: without one, an activity's
        // lines on Strava would be sent without its summits meanwhile.
        $this->addSql("UPDATE summit_checks SET checked_at = '2000-01-01T00:00:00Z'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SELECT 1');
    }
}
