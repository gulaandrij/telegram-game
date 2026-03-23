<?php

namespace App\Tests\Game;

use App\Entity\Character;
use App\Entity\DungeonMap;
use App\Entity\GameSession;
use App\Entity\Tile;
use App\Entity\User;
use App\Game\Infrastructure\ConfigLoader;
use App\Game\Infrastructure\DungeonGenerator;
use App\Repository\GameSessionRepository;
use App\Repository\UserRepository;
use App\Service\GameEngine;
use App\Service\TelegramNotifier;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
class GameEngineTest extends TestCase
{
    private GameEngine $gameEngine;

    /** @var ConfigLoader&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $configLoader;

    /** @var DungeonGenerator&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $dungeonGenerator;

    /** @var GameSessionRepository&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $gameRepository;

    /** @var UserRepository&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $userRepository;

    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $entityManager;

    /** @var TelegramNotifier&\PHPUnit\Framework\MockObject\MockObject */
    private \PHPUnit\Framework\MockObject\MockObject $notifier;

    protected function setUp(): void
    {
        $this->configLoader = $this->createMock(ConfigLoader::class);
        $this->dungeonGenerator = $this->createMock(DungeonGenerator::class);
        $this->gameRepository = $this->createMock(GameSessionRepository::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->notifier = $this->createMock(TelegramNotifier::class);

        $this->gameEngine = new GameEngine(
            $this->configLoader,
            $this->dungeonGenerator,
            $this->gameRepository,
            $this->userRepository,
            $this->entityManager,
            $this->notifier
        );
    }

    public function testStartNewGame(): void
    {
        $heroConfig = [
            'name' => 'Warrior',
            'type' => 'warrior',
            'hp' => 100,
            'attack' => 10,
            'defense' => 5,
            'symbol' => 'W'
        ];

        $this->configLoader->method('getHeroConfig')->willReturn($heroConfig);
        $this->dungeonGenerator->method('generate')->willReturn(new DungeonMap(10, 10, 1));

        $this->gameRepository->expects($this->once())->method('save');
        $this->entityManager->expects($this->once())->method('flush');

        $sessionId = 'test_session';
        $session = $this->gameEngine->startNewGame($sessionId, 'warrior');

        $this->assertInstanceOf(GameSession::class, $session);
        $this->assertEquals($sessionId, $session->id);
        $this->assertEquals('Warrior', $session->hero->name);
        $this->assertEquals('warrior', $session->hero->type);
        $this->assertEquals(1, $session->map->level);
        $this->assertCount(1, $session->log);
    }

    public function testMoveHeroToEmptyTile(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1);
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);
        $this->gameRepository->expects($this->once())->method('save');
        $this->entityManager->expects($this->once())->method('flush');

        $this->gameEngine->moveHero('session_1', 1, 0);

        $this->assertEquals(2, $hero->x);
        $this->assertEquals(1, $hero->y);
        $this->assertTrue($map->getTile(2, 1)->visited);
    }

    public function testVisitedFlagUpdates(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1);
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY, false);
            }
        }

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        // Check initial state (should be false for distance 1 tiles before any move)
        // Wait, startNewGame calls updateVision. But here we manually create session.
        $this->assertFalse($map->getTile(2, 1)->visited);
        $this->assertFalse($map->getTile(2, 2)->visited);

        $this->gameEngine->moveHero('session_1', 1, 0);

        // Hero is at (2, 1)
        // Distance 1 includes (1,0), (2,0), (3,0), (1,1), (2,1), (3,1), (1,2), (2,2), (3,2)
        $this->assertTrue($map->getTile(2, 1)->visited);
        $this->assertTrue($map->getTile(2, 2)->visited);
        $this->assertTrue($map->getTile(3, 1)->visited);
        $this->assertTrue($map->getTile(3, 2)->visited);
        $this->assertTrue($map->getTile(1, 1)->visited);
    }

    public function testCombatAndLooting(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 0, 'H', 1, 1);
        $lootPool = [
            ['name' => 'gold coin', 'type' => 'gold', 'stats' => ['amount' => 5]],
            ['name' => 'health potion', 'type' => 'potion', 'stats' => ['hp' => 20]]
        ];
        $monster = new Character('Goblin', 15, 15, 5, 0, 'g', 2, 1, $lootPool);

        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->addMonster($monster);

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        $this->gameEngine->moveHero('session_1', 1, 0);

        // Hero attacks Goblin: 15 - 10 = 5 HP. Goblin HP left: 5/15
        // Goblin attacks Hero: 100 - 5 = 95 HP.
        // Hero attacks Goblin: 5 - 10 = -5 HP -> Goblin dies.
        $this->assertEquals(0, $monster->hp);
        $this->assertFalse($monster->isAlive());
        $this->assertEquals(95, $hero->hp);

        // Hero should have moved to the monster's tile
        $this->assertEquals(2, $hero->x);
        $this->assertEquals(1, $hero->y);

        // Experience should be gained: monster level 1 * 20 = 20
        $this->assertEquals(20, $hero->exp);
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'You gained 20 experience!')) !== []);

        // Either gold or potion was looted
        $this->assertTrue($hero->gold === 5 || count($hero->inventory) === 1);
    }

    public function testWeightedTreasureLooting(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->setTile(2, 1, Tile::TYPE_TREASURE);

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        $itemConfigs = [
            'common_sword' => [
                'name' => 'Common Sword',
                'type' => 'item',
                'drop_chance' => 100,
                'stats' => ['attack' => 1],
                'classes' => ['warrior'],
                'description' => 'A common sword.'
            ],
            'legendary_sword' => [
                'name' => 'Legendary Sword',
                'type' => 'item',
                'drop_chance' => 1,
                'stats' => ['attack' => 100],
                'classes' => ['warrior'],
                'description' => 'A legendary sword.'
            ]
        ];
        $this->configLoader->method('getItemConfigs')->willReturn($itemConfigs);

        $this->gameEngine->moveHero('session_1', 1, 0);

        // Hero moved to (2,1), which was a treasure tile
        $this->assertEquals(2, $hero->x);
        $this->assertEquals(Tile::TYPE_EMPTY, $map->getTile(2, 1)->type);
        $this->assertCount(1, $hero->inventory);
        $this->assertTrue(str_contains(end($session->log), 'You found a treasure:'));
        $this->assertNotEmpty($hero->inventory[0]['description']);
    }

    public function testMerchantWeightedStock(): void
    {
        $map = new DungeonMap(10, 10, 1);
        // Fill map with empty tiles so merchant can be placed
        for ($y = 0; $y < 10; $y++) {
            for ($x = 0; $x < 10; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $itemConfigs = [
            'common' => ['name' => 'C', 'type' => 'item', 'drop_chance' => 100, 'stats' => [], 'description' => 'desc'],
            'rare' => ['name' => 'R', 'type' => 'item', 'drop_chance' => 1, 'stats' => [], 'description' => 'desc'],
            'potion' => ['name' => 'P', 'type' => 'potion', 'drop_chance' => 100, 'stats' => [], 'description' => 'desc'],
        ];
        $this->configLoader->method('getItemConfigs')->willReturn($itemConfigs);
        $this->configLoader->method('getRoomConfigs')->willReturn(['merchant' => [['description' => 'M']]]);

        $reflection = new \ReflectionClass(DungeonGenerator::class);
        $method = $reflection->getMethod('addMerchantRoom');
        $method->setAccessible(true);

        $generator = new DungeonGenerator($this->configLoader, $this->createMock(\App\Game\Infrastructure\MapValidator::class));
        $method->invoke($generator, $map);

        $this->assertNotEmpty($map->merchantStock);
        $this->assertCount(5, $map->merchantStock); // 3 items + 2 potions
        foreach ($map->merchantStock as $item) {
            $this->assertArrayHasKey('description', $item);
        }
    }

    public function testUsePotion(): void
    {
        $hero = new Character('Hero', 50, 100, 10, 0, 'H', 1, 1, [], [
            ['name' => 'health potion', 'type' => 'potion', 'stats' => ['hp' => 20]]
        ]);
        $map = new DungeonMap(5, 5);
        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        $this->gameEngine->useItem('session_1', 0);

        $this->assertEquals(70, $hero->hp);
        $this->assertCount(0, $hero->inventory);
    }

    public function testEquipItem(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [
            ['name' => 'shield', 'type' => 'item', 'slot' => 'hand', 'hands' => 1, 'stats' => ['defense' => 5]],
            ['name' => 'iron_sword', 'type' => 'item', 'slot' => 'hand', 'hands' => 1, 'stats' => ['attack' => 5]],
            ['name' => 'great_axe', 'type' => 'item', 'slot' => 'hand', 'hands' => 2, 'stats' => ['attack' => 15]],
            ['name' => 'plate_mail', 'type' => 'item', 'slot' => 'chest', 'stats' => ['defense' => 8]],
        ]);
        $map = new DungeonMap(5, 5);
        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        // Equip shield
        $this->gameEngine->useItem('session_1', 0);
        $this->assertTrue($hero->inventory[0]['equipped']);
        $this->assertEquals(10, $hero->getEffectiveDefense());

        // Equip sword
        $this->gameEngine->useItem('session_1', 1);
        $this->assertTrue($hero->inventory[1]['equipped']);
        $this->assertEquals(15, $hero->getEffectiveAttack());

        // Try to equip great axe (needs 2 hands, both occupied)
        $this->gameEngine->useItem('session_1', 2);
        $this->assertFalse($hero->inventory[2]['equipped'] ?? false);
        $this->assertTrue(str_contains(end($session->log), "don't have enough free hands"));

        // Unequip shield and sword
        $this->gameEngine->useItem('session_1', 0);
        $this->gameEngine->useItem('session_1', 1);

        // Equip great axe
        $this->gameEngine->useItem('session_1', 2);
        $this->assertTrue($hero->inventory[2]['equipped']);
        $this->assertEquals(25, $hero->getEffectiveAttack());

        // Equip plate mail
        $this->gameEngine->useItem('session_1', 3);
        $this->assertTrue($hero->inventory[3]['equipped']);
        $this->assertEquals(13, $hero->getEffectiveDefense());
    }

    public function testCombatWithEquipment(): void
    {
        // Hero has 10 attack, 0 defense. Monster has 10 attack, 0 defense.
        $hero = new Character('Hero', 100, 100, 10, 0, 'H', 1, 1, [], [
            ['name' => 'armor', 'type' => 'item', 'stats' => ['defense' => 5], 'equipped' => true]
        ]);
        $monster = new Character('Goblin', 20, 20, 10, 0, 'g', 2, 1);

        $map = new DungeonMap(5, 5);
        $map->setTile(1, 1, Tile::TYPE_EMPTY);
        $map->setTile(2, 1, Tile::TYPE_EMPTY);
        $map->addMonster($monster);

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        $this->gameEngine->moveHero('session_1', 1, 0);

        // Round 1:
        // Hero attacks Goblin: 10 attack - 0 defense = 10 damage. Goblin HP 20 -> 10.
        // Goblin attacks Hero: 10 attack - 5 defense = 5 damage. Hero HP 100 -> 95.
        // Round 2:
        // Hero attacks Goblin: 10 attack - 0 defense = 10 damage. Goblin HP 10 -> 0.
        // Goblin is dead, no counter-attack.

        $this->assertEquals(0, $monster->hp);
        $this->assertEquals(95, $hero->hp);
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'Hero attacks Goblin for 10 damage. (Goblin HP left: 10/20)')) !== []);
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'Goblin is defeated!')) !== []);
        // Hero should move to (2, 1)
        $this->assertEquals(2, $hero->x);
        $this->assertEquals(1, $hero->y);
    }

    public function testClassRestrictedEquipment(): void
    {
        $hero = new Character('Mage', 100, 100, 10, 5, 'M', 1, 1, [], [
            ['name' => 'Plate Mail', 'type' => 'item', 'stats' => ['defense' => 8], 'classes' => ['warrior']]
        ], 0, 0, 0, 'mage');
        $map = new DungeonMap(5, 5);
        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        // Try to equip Plate Mail as Mage
        $this->gameEngine->useItem('session_1', 0);

        $this->assertFalse($hero->inventory[0]['equipped'] ?? false);
        $this->assertTrue(str_contains(end($session->log), 'cannot equip'));
        $this->assertEquals(5, $hero->getEffectiveDefense());

        // Now try with Warrior
        $hero->type = 'warrior';
        $this->gameEngine->useItem('session_1', 0);
        $this->assertTrue($hero->inventory[0]['equipped']);
        $this->assertEquals(13, $hero->getEffectiveDefense());
    }

    public function testGoldPersistenceBetweenSessions(): void
    {
        $username = 'player1';
        $user = new User($username, 50);

        $this->userRepository->method('findOneByUsername')
            ->with($username)
            ->willReturn($user);

        $heroConfig = [
            'name' => 'Warrior',
            'type' => 'warrior',
            'hp' => 100,
            'attack' => 10,
            'defense' => 5,
            'symbol' => 'W'
        ];
        $this->configLoader->method('getHeroConfig')->willReturn($heroConfig);
        $this->dungeonGenerator->method('generate')->willReturn(new DungeonMap(10, 10, 1));

        // Start new game - hero should have 50 gold from user
        $session = $this->gameEngine->startNewGame('session_1', 'warrior', $username);
        $this->assertEquals(50, $session->hero->gold);

        // Simulate gaining gold
        $session->hero->gold += 25;

        // Simulate dying to persist gold
        $session->hero->hp = 0;

        $this->gameRepository->method('find')->willReturn($session);
        $this->userRepository->expects($this->once())
            ->method('save')
            ->with($this->callback(fn(User $u): bool => $u->username === $username && $u->gold === 75));

        $this->gameEngine->moveHero('session_1', 0, 0);

        $this->assertTrue($session->isFinished);
        $this->assertEquals(75, $user->gold);
    }

    public function testMapLevelProgression(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1);
        $map1 = new DungeonMap(10, 10, 1);
        $map1->setTile(2, 1, Tile::TYPE_EXIT);

        $map2 = new DungeonMap(10, 10, 2);
        $map2->setTile(1, 1, Tile::TYPE_ENTRANCE);

        $session = new GameSession('session_1', $hero, $map1);
        $this->gameRepository->method('find')->willReturn($session);

        $this->dungeonGenerator->expects($this->once())
            ->method('generate')
            ->with(10, 10, $hero, 2)
            ->willReturn($map2);

        $this->gameEngine->moveHero('session_1', 1, 0);

        $this->assertEquals(2, $session->map->level);
        $this->assertEquals(1, $hero->x);
        $this->assertEquals(1, $hero->y);
        $this->assertTrue(str_contains(end($session->log), 'You found the exit to level 2!'));
    }

    public function testMerchantInteraction(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [], 100);
        $map = new DungeonMap(10, 10, 1);
        $map->setTile(1, 1, Tile::TYPE_MERCHANT);
        $map->merchantStock = [
            ['id' => 'iron_sword', 'name' => 'Iron Sword', 'type' => 'item', 'price' => 50, 'stats' => ['attack' => 5]]
        ];

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        // Buy item
        $this->gameEngine->buyItem('session_1', 0);

        $this->assertEquals(50, $hero->gold);
        $this->assertCount(1, $hero->inventory);
        $this->assertEquals('Iron Sword', $hero->inventory[0]['name']);

        // Sell item
        $this->gameEngine->sellItem('session_1', 0);
        $this->assertEquals(75, $hero->gold); // 50% of 50 is 25. 50 + 25 = 75.
        $this->assertCount(0, $hero->inventory);

        // Move away from merchant
        $map->setTile(2, 1, Tile::TYPE_EMPTY);
        $this->gameEngine->moveHero('session_1', 1, 0);
        $this->assertEquals(Tile::TYPE_EMPTY, $map->getTile(1, 1)->type);
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'The merchant has left.')) !== []);
    }

    public function testLevelUp(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [], 0, 0, 0, 'warrior');
        $hero->exp = 90;
         // Needs 10 more for level 2 (level 1 * 100 = 100)
        $monster = new Character('Goblin', 5, 5, 5, 0, 'g', 2, 1);
        $monster->level = 1;

        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY);
            }
        }

        $map->addMonster($monster);

        $user = new User('anonymous');
        $user->telegramChatId = '123456';
        $this->userRepository->method('findOneByUsername')->willReturn($user);

        $session = new GameSession('session_1', $hero, $map, [], false, false, 'anonymous');
        $this->gameRepository->method('find')->willReturn($session);

        $this->notifier->expects($this->once())
            ->method('notify')
            ->with($user, $this->stringContains('LEVEL UP!'));

        $this->gameEngine->moveHero('session_1', 1, 0);

        $this->assertEquals(2, $hero->level);
        $this->assertEquals(10, $hero->exp); // 90 + 20 - 100 = 10
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'LEVEL UP! You are now level 2!')) !== []);
        // Warrior bonus: +3 attack, +2 defense
        $this->assertEquals(13, $hero->attack);
        $this->assertEquals(7, $hero->defense);
        // Heal bonus: maxHp + 20 = 120
        $this->assertEquals(120, $hero->maxHp);
        $this->assertEquals(120, $hero->hp);
    }

    public function testMerchantInteractionOnlyOnMerchantTile(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1, [], [
            ['name' => 'iron_sword', 'price' => 50, 'level' => 1]
        ], 100);
        $map = new DungeonMap(5, 5);
        $map->setTile(1, 1, Tile::TYPE_EMPTY); // Not a merchant
        $map->merchantStock = [
            ['name' => 'Super Sword', 'price' => 50, 'level' => 1]
        ];

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        // Try to buy
        $this->gameEngine->buyItem('session_1', 0);
        $this->assertEquals(100, $hero->gold);
        $this->assertCount(1, $hero->inventory);
        $this->assertNotCount(0, array_filter($session->log, fn(string $l): bool => str_contains($l, 'You are not at a merchant.')));

        // Try to sell
        $this->gameEngine->sellItem('session_1', 0);
        $this->assertEquals(100, $hero->gold);
        $this->assertCount(1, $hero->inventory);
        $this->assertNotCount(0, array_filter($session->log, fn(string $l): bool => str_contains($l, 'You are not at a merchant.')));
    }

    public function testRoomDescriptionIsLogged(): void
    {
        $hero = new Character('Hero', 100, 100, 10, 5, 'H', 1, 1);
        $map = new DungeonMap(5, 5);
        for ($y = 0; $y < 5; $y++) {
            for ($x = 0; $x < 5; $x++) {
                $map->setTile($x, $y, Tile::TYPE_EMPTY, false, sprintf('Room at %d,%d', $x, $y));
            }
        }

        $session = new GameSession('session_1', $hero, $map);
        $this->gameRepository->method('find')->willReturn($session);

        $this->gameEngine->moveHero('session_1', 1, 0);

        // Hero moved to (2,1)
        $this->assertTrue(array_filter($session->log, fn(string $l): bool => str_contains($l, 'Room at 2,1')) !== []);
    }
}
