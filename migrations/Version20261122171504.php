<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261122171504 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE round (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, team_points INTEGER NOT NULL, end_reason VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, game_id INTEGER NOT NULL, referee_id INTEGER NOT NULL, reader_team_id INTEGER DEFAULT NULL, winner_id INTEGER DEFAULT NULL, CONSTRAINT FK_C5EEEA34E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344A087CA2 FOREIGN KEY (referee_id) REFERENCES player (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344B016062 FOREIGN KEY (reader_team_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA345DFCD4B8 FOREIGN KEY (winner_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_C5EEEA34E48FD905 ON round (game_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344A087CA2 ON round (referee_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344B016062 ON round (reader_team_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA345DFCD4B8 ON round (winner_id)');
        $this->addSql('CREATE TABLE round_event (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, message VARCHAR(255) NOT NULL, points INTEGER NOT NULL, round_id INTEGER NOT NULL, team_id INTEGER DEFAULT NULL, CONSTRAINT FK_EDDD1E5EA6005CA0 FOREIGN KEY (round_id) REFERENCES round (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_EDDD1E5E296CD8AE FOREIGN KEY (team_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_EDDD1E5EA6005CA0 ON round_event (round_id)');
        $this->addSql('CREATE INDEX IDX_EDDD1E5E296CD8AE ON round_event (team_id)');
        $this->addSql('CREATE TABLE round_participant (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, position INTEGER NOT NULL, status VARCHAR(20) NOT NULL, laughs INTEGER NOT NULL, round_id INTEGER NOT NULL, player_id INTEGER NOT NULL, team_id INTEGER NOT NULL, CONSTRAINT FK_80EC5472A6005CA0 FOREIGN KEY (round_id) REFERENCES round (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_80EC547299E6F5DF FOREIGN KEY (player_id) REFERENCES player (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_80EC5472296CD8AE FOREIGN KEY (team_id) REFERENCES team (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_80EC5472A6005CA0 ON round_participant (round_id)');
        $this->addSql('CREATE INDEX IDX_80EC547299E6F5DF ON round_participant (player_id)');
        $this->addSql('CREATE INDEX IDX_80EC5472296CD8AE ON round_participant (team_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB NOT NULL)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes) SELECT id, code, name, admin_token, status, created_at, naming_notes FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE round');
        $this->addSql('DROP TABLE round_event');
        $this->addSql('DROP TABLE round_participant');
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB DEFAULT \'[]\' NOT NULL)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes) SELECT id, code, name, admin_token, status, created_at, naming_notes FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
    }
}
