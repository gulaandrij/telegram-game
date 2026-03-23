<?php

namespace App\Tests\Game;

use App\Entity\Character;
use App\Entity\DungeonMap;
use App\Entity\Tile;
use App\Game\Infrastructure\ConfigLoader;
use App\Game\Infrastructure\MapValidator;
use PHPUnit\Framework\TestCase;

class MapValidatorTest extends TestCase
{
    private MapValidator $validator;

    /** @var ConfigLoader&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $configLoader;

    protected function setUp(): void
    {
        $this->configLoader = $this->createMock(ConfigLoader::class);
        $this->validator = new MapValidator($this->configLoader);
    }

    public function testIsSolvableEmptyPath(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_WALL);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(1, 2, Tile::TYPE_EMPTY);
        $map->setTile(1, 3, Tile::TYPE_EXIT);

        // Add a boss to make it non-skippable
        $boss = new Character('Boss', 10, 10, 5, 0, 'B', 1, 2);
        $map->addMonster($boss);

        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        $this->assertTrue($this->validator->isSolvable($map, $hero));
    }

    public function testIsSolvableBlockedPath(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_WALL);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(3, 3, Tile::TYPE_EXIT);
        // (1,1) and (3,3) are passable, but they are surrounded by walls.

        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        $this->assertFalse($this->validator->isSolvable($map, $hero));
    }

    public function testIsSolvableWithWeakMonster(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(1, 4, Tile::TYPE_EXIT);

        // Block all paths to exit except through a boss and a monster
        for ($x = 0; $x < 5; $x++) {
            $map->setTile($x, 2, Tile::TYPE_WALL);
            $map->setTile($x, 3, Tile::TYPE_WALL);
        }

        $map->setTile(1, 2, Tile::TYPE_EMPTY); // Monster here
        $map->setTile(1, 3, Tile::TYPE_EMPTY); // Boss here

        $monster = new Character('Goblin', 10, 10, 5, 0, 'g', 1, 2);
        $map->addMonster($monster);

        $boss = new Character('Boss', 10, 10, 5, 0, 'B', 1, 3);
        $map->addMonster($boss);

        $hero = new Character('Hero', 100, 100, 20, 10, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        $this->assertTrue($this->validator->isSolvable($map, $hero));
    }

    public function testIsUnsolvableWithStrongMonster(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(1, 3, Tile::TYPE_EXIT);

        // Block all paths to exit except through a monster
        $map->setTile(0, 2, Tile::TYPE_WALL);
        $map->setTile(1, 2, Tile::TYPE_EMPTY); // Monster here
        $map->setTile(2, 2, Tile::TYPE_WALL);
        $map->setTile(3, 2, Tile::TYPE_WALL);
        $map->setTile(4, 2, Tile::TYPE_WALL);

        $monster = new Character('Dragon', 1000, 1000, 100, 100, 'D', 1, 2);
        $map->addMonster($monster);

        $hero = new Character('Hero', 10, 10, 5, 0, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        $this->assertFalse($this->validator->isSolvable($map, $hero));
    }

    public function testIsSolvableWithWeakBoss(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(1, 3, Tile::TYPE_EXIT);

        // Block all paths to exit except through a boss
        $map->setTile(0, 2, Tile::TYPE_WALL);
        $map->setTile(1, 2, Tile::TYPE_EMPTY); // Boss here
        $map->setTile(2, 2, Tile::TYPE_WALL);
        $map->setTile(3, 2, Tile::TYPE_WALL);
        $map->setTile(4, 2, Tile::TYPE_WALL);

        $boss = new Character('Boss', 10, 10, 5, 0, 'B', 1, 2);
        $map->addMonster($boss);

        $hero = new Character('Hero', 100, 100, 20, 10, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        $this->assertTrue($this->validator->isSolvable($map, $hero));
    }

    public function testIsUnsolvableWithSkippableBoss(): void
    {
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(1, 3, Tile::TYPE_EXIT);

        // Boss is on one path, but there's another path
        $boss = new Character('Boss', 10, 10, 5, 0, 'B', 1, 2);
        $map->addMonster($boss);

        // Path through (2,2) is open and has no boss
        $map->setTile(2, 2, Tile::TYPE_EMPTY);

        $hero = new Character('Hero', 100, 100, 20, 10, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');

        // Should be false because boss is skippable
        $this->assertFalse($this->validator->isSolvable($map, $hero));
    }

    public function testSolvableWithMerchantItems(): void
    {
        $map = new DungeonMap(5, 5);
        $map->setTile(1, 1, Tile::TYPE_ENTRANCE);
        $map->setTile(3, 3, Tile::TYPE_EXIT);
        $map->setTile(1, 2, Tile::TYPE_MERCHANT);
        $map->setTile(1, 3, Tile::TYPE_EMPTY);
        $map->setTile(2, 3, Tile::TYPE_EMPTY);
        $map->setTile(3, 3, Tile::TYPE_EXIT);

        // Block other paths
        $map->setTile(2, 1, Tile::TYPE_WALL);
        $map->setTile(3, 1, Tile::TYPE_WALL);
        $map->setTile(3, 2, Tile::TYPE_WALL);

        $map->merchantStock = [
            [
                'name' => 'Super Sword',
                'type' => 'item',
                'stats' => ['attack' => 50],
                'price' => 10,
                'equipped' => false
            ]
        ];

        $hero = new Character('Hero', 100, 100, 10, 0, 'H', 1, 1, [], [], 20, 0, 0, 'warrior');
        $monster = new Character('Golem', 50, 50, 10, 20, 'B', 2, 3); // Make it a boss to ensure it's not skippable
        $map->addMonster($monster);

        // Without sword: hero 10 atk vs golem 20 def = 0 dmg. Unsolvable.
        // With sword: hero 60 atk vs golem 20 def = 40 dmg. Solvable.
        // BFS should visit merchant (1,2), buy sword, then go to (2,3) and kill golem.
        $this->assertTrue($this->validator->isSolvable($map, $hero));
    }
}
