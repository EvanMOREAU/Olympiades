<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261122164709 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE team_name_vote (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(80) NOT NULL, player_id INTEGER NOT NULL, CONSTRAINT FK_AAA341F499E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AAA341F499E6F5DF5E237E06 ON team_name_vote (player_id, name)');
        $this->addSql('CREATE INDEX IDX_AAA341F499E6F5DF ON team_name_vote (player_id)');
        $this->addSql('ALTER TABLE game ADD COLUMN naming_notes CLOB NOT NULL DEFAULT \'[]\'');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE team_name_vote');
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at) SELECT id, code, name, admin_token, status, created_at FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
    }
}
