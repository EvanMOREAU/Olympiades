<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261122172521 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB NOT NULL, program_mode VARCHAR(10) NOT NULL, program CLOB NOT NULL, referee_id INTEGER DEFAULT NULL, CONSTRAINT FK_232B318C4A087CA2 FOREIGN KEY (referee_id) REFERENCES player (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes, program_mode, program) SELECT id, code, name, admin_token, status, created_at, naming_notes, \'ordered\', \'["jokes_of_tonton"]\' FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
        $this->addSql('CREATE INDEX IDX_232B318C4A087CA2 ON game (referee_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__round AS SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM round');
        $this->addSql('DROP TABLE round');
        $this->addSql('CREATE TABLE round (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, team_points INTEGER NOT NULL, end_reason VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, game_id INTEGER NOT NULL, reader_team_id INTEGER DEFAULT NULL, winner_id INTEGER DEFAULT NULL, CONSTRAINT FK_C5EEEA34E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344B016062 FOREIGN KEY (reader_team_id) REFERENCES team (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA345DFCD4B8 FOREIGN KEY (winner_id) REFERENCES team (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO round (id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id) SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM __temp__round');
        $this->addSql('DROP TABLE __temp__round');
        $this->addSql('CREATE INDEX IDX_C5EEEA345DFCD4B8 ON round (winner_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344B016062 ON round (reader_team_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA34E48FD905 ON round (game_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB NOT NULL)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes) SELECT id, code, name, admin_token, status, created_at, naming_notes FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__round AS SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM round');
        $this->addSql('DROP TABLE round');
        $this->addSql('CREATE TABLE round (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, team_points INTEGER NOT NULL, end_reason VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, game_id INTEGER NOT NULL, reader_team_id INTEGER DEFAULT NULL, winner_id INTEGER DEFAULT NULL, referee_id INTEGER NOT NULL, CONSTRAINT FK_C5EEEA34E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344B016062 FOREIGN KEY (reader_team_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA345DFCD4B8 FOREIGN KEY (winner_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344A087CA2 FOREIGN KEY (referee_id) REFERENCES player (id) ON UPDATE NO ACTION ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO round (id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id) SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM __temp__round');
        $this->addSql('DROP TABLE __temp__round');
        $this->addSql('CREATE INDEX IDX_C5EEEA34E48FD905 ON round (game_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344B016062 ON round (reader_team_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA345DFCD4B8 ON round (winner_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344A087CA2 ON round (referee_id)');
    }
}
