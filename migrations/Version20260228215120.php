<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260228215120 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE characters (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, hp INTEGER NOT NULL, max_hp INTEGER NOT NULL, attack INTEGER NOT NULL, defense INTEGER NOT NULL, symbol VARCHAR(1) NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, dungeon_map_id INTEGER DEFAULT NULL, CONSTRAINT FK_3A29410E1D72DE9E FOREIGN KEY (dungeon_map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_3A29410E1D72DE9E ON characters (dungeon_map_id)');
        $this->addSql('CREATE TABLE dungeon_maps (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, width INTEGER NOT NULL, height INTEGER NOT NULL)');
        $this->addSql('CREATE TABLE game_sessions (id VARCHAR(255) NOT NULL, log CLOB NOT NULL, is_finished BOOLEAN NOT NULL, is_won BOOLEAN NOT NULL, hero_id INTEGER NOT NULL, map_id INTEGER NOT NULL, PRIMARY KEY (id), CONSTRAINT FK_3124623545B0BCD FOREIGN KEY (hero_id) REFERENCES characters (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_3124623553C55F64 FOREIGN KEY (map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3124623545B0BCD ON game_sessions (hero_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_3124623553C55F64 ON game_sessions (map_id)');
        $this->addSql('CREATE TABLE tiles (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, type VARCHAR(1) NOT NULL, dungeon_map_id INTEGER NOT NULL, CONSTRAINT FK_1C1584BB1D72DE9E FOREIGN KEY (dungeon_map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_1C1584BB1D72DE9E ON tiles (dungeon_map_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE characters');
        $this->addSql('DROP TABLE dungeon_maps');
        $this->addSql('DROP TABLE game_sessions');
        $this->addSql('DROP TABLE tiles');
    }
}
