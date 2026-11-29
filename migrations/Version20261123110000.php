<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dernier signe de vie de l\'hôte (fermeture des parties abandonnées)';
    }

    public function up(Schema $schema): void
    {
        // Base neuve : la colonne a déjà été créée par la migration 20261123003037.
        $this->skipIf($schema->getTable('game')->hasColumn('last_seen_at'), 'La colonne last_seen_at existe déjà.');
        $this->addSql('ALTER TABLE game ADD COLUMN last_seen_at DATETIME DEFAULT \'1970-01-01 00:00:00\' NOT NULL');
        $this->addSql('UPDATE game SET last_seen_at = CURRENT_TIMESTAMP');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP COLUMN last_seen_at');
    }
}
