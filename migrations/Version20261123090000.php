<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261123090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nombre maximum de joueurs réglable par partie';
    }

    public function up(Schema $schema): void
    {
        // Base neuve : la colonne a déjà été créée par la migration 20261123003037.
        $this->skipIf($schema->getTable('game')->hasColumn('max_players'), 'La colonne max_players existe déjà.');
        $this->addSql('ALTER TABLE game ADD COLUMN max_players INTEGER DEFAULT 20 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP COLUMN max_players');
    }
}
