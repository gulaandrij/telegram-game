<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260301020326 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, username VARCHAR(255) NOT NULL, gold INTEGER DEFAULT 0 NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9F85E0677 ON users (username)');
        $this->addSql('ALTER TABLE game_sessions ADD COLUMN username VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE users');
        $this->addSql('CREATE TEMPORARY TABLE __temp__game_sessions AS SELECT id, log, is_finished, is_won, hero_id, map_id FROM game_sessions');
        $this->addSql('DROP TABLE game_sessions');
        $this->addSql('CREATE TABLE game_sessions (id VARCHAR(255) NOT NULL, log CLOB NOT NULL, is_finished BOOLEAN NOT NULL, is_won BOOLEAN NOT NULL, hero_id INTEGER NOT NULL, map_id INTEGER NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_3124623545B0BCD FOREIGN KEY (hero_id) REFERENCES characters (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3124623553C55F64 FOREIGN KEY (map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO game_sessions (id, log, is_finished, is_won, hero_id, map_id) SELECT id, log, is_finished, is_won, hero_id, map_id FROM __temp__game_sessions');
        $this->addSql('DROP TABLE __temp__game_sessions');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3124623545B0BCD ON game_sessions (hero_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3124623553C55F64 ON game_sessions (map_id)');
    }
}
