<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260301032542 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE tiles ADD COLUMN description CLOB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__tiles AS SELECT id, x, y, type, visited, dungeon_map_id FROM tiles');
        $this->addSql('DROP TABLE tiles');
        $this->addSql('CREATE TABLE tiles (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, x INTEGER NOT NULL, y INTEGER NOT NULL, type VARCHAR(1) NOT NULL, visited BOOLEAN DEFAULT 0 NOT NULL, dungeon_map_id INTEGER NOT NULL, CONSTRAINT FK_1C1584BB1D72DE9E FOREIGN KEY (dungeon_map_id) REFERENCES dungeon_maps (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO tiles (id, x, y, type, visited, dungeon_map_id) SELECT id, x, y, type, visited, dungeon_map_id FROM __temp__tiles');
        $this->addSql('DROP TABLE __temp__tiles');
        $this->addSql('CREATE INDEX IDX_1C1584BB1D72DE9E ON tiles (dungeon_map_id)');
    }
}
