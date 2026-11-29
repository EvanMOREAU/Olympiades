<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261123003037 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Cette migration recopie les colonnes max_players et last_seen_at, que les migrations 20261123090000 et
        // 20261123110000 (plus tardives dans l'ordre) ajoutent. Sur une base neuve elles n'existent pas encore :
        // on les crée ici, et ces deux migrations se désactivent quand la colonne est déjà là.
        $game = $schema->getTable('game');
        if (!$game->hasColumn('max_players')) {
            $this->addSql('ALTER TABLE game ADD COLUMN max_players INTEGER DEFAULT 20 NOT NULL');
        }
        if (!$game->hasColumn('last_seen_at')) {
            $this->addSql('ALTER TABLE game ADD COLUMN last_seen_at DATETIME DEFAULT \'1970-01-01 00:00:00\' NOT NULL');
        }
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes, program_mode, program, max_players, last_seen_at FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB NOT NULL, program_mode VARCHAR(10) NOT NULL, program CLOB NOT NULL, max_players INTEGER DEFAULT 20 NOT NULL, last_seen_at DATETIME DEFAULT \'1970-01-01 00:00:00\' NOT NULL, version INTEGER DEFAULT 0 NOT NULL)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes, program_mode, program, max_players, last_seen_at) SELECT id, code, name, admin_token, status, created_at, naming_notes, program_mode, program, max_players, last_seen_at FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
        $this->addSql('ALTER TABLE player ADD COLUMN referee BOOLEAN DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE round ADD COLUMN state CLOB DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__game AS SELECT id, code, name, admin_token, status, created_at, naming_notes, last_seen_at, max_players, program_mode, program FROM game');
        $this->addSql('DROP TABLE game');
        $this->addSql('CREATE TABLE game (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, code VARCHAR(8) NOT NULL, name VARCHAR(80) NOT NULL, admin_token VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, naming_notes CLOB NOT NULL, last_seen_at DATETIME DEFAULT \'1970-01-01 00:00:00\' NOT NULL, max_players INTEGER DEFAULT 20 NOT NULL, program_mode VARCHAR(10) NOT NULL, program CLOB NOT NULL, referee_id INTEGER DEFAULT NULL, CONSTRAINT FK_232B318C4A087CA2 FOREIGN KEY (referee_id) REFERENCES player (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO game (id, code, name, admin_token, status, created_at, naming_notes, last_seen_at, max_players, program_mode, program) SELECT id, code, name, admin_token, status, created_at, naming_notes, last_seen_at, max_players, program_mode, program FROM __temp__game');
        $this->addSql('DROP TABLE __temp__game');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_232B318C77153098 ON game (code)');
        $this->addSql('CREATE INDEX IDX_232B318C4A087CA2 ON game (referee_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__player AS SELECT id, name, token, joined_at, game_id, team_id FROM player');
        $this->addSql('DROP TABLE player');
        $this->addSql('CREATE TABLE player (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(30) NOT NULL, token VARCHAR(64) NOT NULL, joined_at DATETIME NOT NULL, game_id INTEGER NOT NULL, team_id INTEGER DEFAULT NULL, CONSTRAINT FK_98197A65E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_98197A65296CD8AE FOREIGN KEY (team_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO player (id, name, token, joined_at, game_id, team_id) SELECT id, name, token, joined_at, game_id, team_id FROM __temp__player');
        $this->addSql('DROP TABLE __temp__player');
        $this->addSql('CREATE INDEX IDX_98197A65E48FD905 ON player (game_id)');
        $this->addSql('CREATE INDEX IDX_98197A65296CD8AE ON player (team_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__round AS SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM round');
        $this->addSql('DROP TABLE round');
        $this->addSql('CREATE TABLE round (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, number INTEGER NOT NULL, type VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL, team_points INTEGER NOT NULL, end_reason VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, game_id INTEGER NOT NULL, reader_team_id INTEGER DEFAULT NULL, winner_id INTEGER DEFAULT NULL, CONSTRAINT FK_C5EEEA34E48FD905 FOREIGN KEY (game_id) REFERENCES game (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA344B016062 FOREIGN KEY (reader_team_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_C5EEEA345DFCD4B8 FOREIGN KEY (winner_id) REFERENCES team (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO round (id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id) SELECT id, number, type, status, team_points, end_reason, created_at, game_id, reader_team_id, winner_id FROM __temp__round');
        $this->addSql('DROP TABLE __temp__round');
        $this->addSql('CREATE INDEX IDX_C5EEEA34E48FD905 ON round (game_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA344B016062 ON round (reader_team_id)');
        $this->addSql('CREATE INDEX IDX_C5EEEA345DFCD4B8 ON round (winner_id)');
    }
}
