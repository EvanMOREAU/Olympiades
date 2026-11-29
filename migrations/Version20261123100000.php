<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date des annonces d\'épreuve (disparition automatique à l\'écran)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE round_event ADD COLUMN created_at DATETIME DEFAULT \'1970-01-01 00:00:00\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE round_event DROP COLUMN created_at');
    }
}
