<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260301020843 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE characters ADD COLUMN level INTEGER DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE dungeon_maps ADD COLUMN level INTEGER DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE dungeon_maps ADD COLUMN merchant_stock CLOB DEFAULT \'[]\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__characters AS SELECT id, name, hp, max_hp, attack, defense, symbol, x, y, loot_pool, inventory, gold, mana, max_mana, type, dungeon_map_id FROM characters');
        $this->addSql('DROP TABLE characters');
        $this->addSql('CREATE TABLE characters (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, hp INTEGER NOT NULL, max_hp INTEGER NOT NULL, attack INTEGER NOT NULL, defense INTEGER NOT NULL, symbol VARCHAR(1) NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, loot_pool CLOB DEFAULT \'[]\' NOT NULL, inventory CLOB DEFAULT \'[]\' NOT NULL, gold INTEGER DEFAULT 0 NOT NULL, mana INTEGER DEFAULT 0 NOT NULL, max_mana INTEGER DEFAULT 0 NOT NULL, type VARCHAR(255) DEFAULT NULL, dungeon_map_id INTEGER DEFAULT NULL, CONSTRAINT FK_3A29410E1D72DE9E FOREIGN KEY (dungeon_map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO characters (id, name, hp, max_hp, attack, defense, symbol, x, y, loot_pool, inventory, gold, mana, max_mana, type, dungeon_map_id) SELECT id, name, hp, max_hp, attack, defense, symbol, x, y, loot_pool, inventory, gold, mana, max_mana, type, dungeon_map_id FROM __temp__characters');
        $this->addSql('DROP TABLE __temp__characters');
        $this->addSql('CREATE INDEX IDX_3A29410E1D72DE9E ON characters (dungeon_map_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__dungeon_maps AS SELECT id, width, height FROM dungeon_maps');
        $this->addSql('DROP TABLE dungeon_maps');
        $this->addSql('CREATE TABLE dungeon_maps (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, width INTEGER NOT NULL, height INTEGER NOT NULL)');
        $this->addSql('INSERT INTO dungeon_maps (id, width, height) SELECT id, width, height FROM __temp__dungeon_maps');
        $this->addSql('DROP TABLE __temp__dungeon_maps');
    }
}
