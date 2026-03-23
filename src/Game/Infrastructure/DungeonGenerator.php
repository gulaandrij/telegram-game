<?php

namespace App\Game\Infrastructure;

use App\Entity\Character;
use App\Entity\DungeonMap;
use App\Entity\Tile;

class DungeonGenerator
{
    public function __construct(
        private readonly ConfigLoader $configLoader,
        private readonly MapValidator $mapValidator
    ) {
    }

    public function generate(int $width, int $height, ?Character $hero = null, int $level = 1): DungeonMap
    {
        $attempts = 0;
        $maxAttempts = 100;

        while ($attempts < $maxAttempts) {
            $map = $this->doGenerate($width, $height, $level);
            if (!$hero instanceof \App\Entity\Character || $this->mapValidator->isSolvable($map, $hero)) {
                return $map;
            }

            $attempts++;
        }

        throw new \RuntimeException(sprintf('Failed to generate a solvable dungeon map after %d attempts.', $maxAttempts));
    }

    /**
     * @param array<string, mixed> $configs
     * @param string $type
     * @return string|null
     */
    private function getRandomDescription(array $configs, string $type): ?string
    {
        if (isset($configs[$type]) && is_array($configs[$type]) && $configs[$type] !== []) {
            $descConfig = $configs[$type][array_rand($configs[$type])];
            return $descConfig['description'] ?? null;
        }

        return null;
    }

    private function doGenerate(int $width, int $height, int $level): DungeonMap
    {
        $map = new DungeonMap($width, $height, $level);
        $roomConfigs = $this->configLoader->getRoomConfigs();

        // Simple dungeon generation: fill with empty tiles and add walls around
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if ($x === 0 || $x === $width - 1 || $y === 0 || $y === $height - 1) {
                    $map->setTile($x, $y, Tile::TYPE_WALL);
                } else {
                    $description = $this->getRandomDescription($roomConfigs, 'empty');
                    $map->setTile($x, $y, Tile::TYPE_EMPTY, false, $description);
                }
            }
        }

        // Add some random walls
        for ($i = 0; $i < ($width * $height) / 5; $i++) {
            $x = random_int(1, $width - 2);
            $y = random_int(1, $height - 2);
            $map->setTile($x, $y, Tile::TYPE_WALL);
        }

        // Ensure entrance and exit
        $map->setTile(1, 1, Tile::TYPE_ENTRANCE, false, $this->getRandomDescription($roomConfigs, 'entrance'));
        $exitX = $width - 2;
        $exitY = $height - 2;
        $map->setTile($exitX, $exitY, Tile::TYPE_EXIT, false, $this->getRandomDescription($roomConfigs, 'exit'));

        // Add monsters
        $monsterConfigs = $this->configLoader->getMonsterConfigs();
        $byType = [
            'simple' => [],
            'medium' => [],
            'hard' => [],
            'boss' => [],
        ];

        foreach ($monsterConfigs as $type => $config) {
            $mType = $config['type'] ?? 'simple';
            $byType[$mType][] = $config;
        }

        // Block exit with a boss
        if (isset($byType['boss']) && $byType['boss'] !== []) {
            $bossConfig = $byType['boss'][random_int(0, count($byType['boss']) - 1)];
            // Place boss next to exit if possible, or ON the exit path
            // For now, place it at (width-3, height-2) or (width-2, height-3) to block
            $bossX = $exitX - 1;
            $bossY = $exitY;

            // Make sure the tile is empty (not a wall) to place a monster
            $description = $this->getRandomDescription($roomConfigs, 'monster');
            $map->setTile($bossX, $bossY, Tile::TYPE_EMPTY, false, $description);
            $this->addMonsterToMap($map, $bossConfig, $bossX, $bossY, $level);
        }

        // Add other monsters
        $otherMonsterPool = array_merge($byType['simple'], $byType['medium'], $byType['hard']);
        if ($otherMonsterPool !== []) {
            for ($i = 0; $i < 10; $i++) {
                $x = random_int(1, $width - 2);
                $y = random_int(1, $height - 2);

                if ($map->getTile($x, $y)->type === Tile::TYPE_EMPTY
                    && ($x !== 1 || $y !== 1)
                    && ($x !== $exitX || $y !== $exitY)
                    && !$map->getMonsterAt($x, $y)
                ) {
                    $description = $this->getRandomDescription($roomConfigs, 'monster');
                    $map->getTile($x, $y)->description = $description;
                    $config = $otherMonsterPool[random_int(0, count($otherMonsterPool) - 1)];
                    $this->addMonsterToMap($map, $config, $x, $y, $level);
                }
            }
        }

        // Add treasure room
        $this->addTreasureRoom($map);

        // Add merchant room
        $this->addMerchantRoom($map);

        return $map;
    }

    private function addTreasureRoom(DungeonMap $map): void
    {
        $maxAttempts = 10;
        for ($i = 0; $i < $maxAttempts; $i++) {
            $rx = random_int(1, $map->width - 4);
            $ry = random_int(1, $map->height - 4);

            // Check if 3x3 area is mostly free (not overlapping entrance/exit)
            $canPlace = true;
            for ($y = $ry; $y < $ry + 3; $y++) {
                for ($x = $rx; $x < $rx + 3; $x++) {
                    $tile = $map->getTile($x, $y);
                    if ($tile->type === Tile::TYPE_ENTRANCE || $tile->type === Tile::TYPE_EXIT || $map->getMonsterAt($x, $y)) {
                        $canPlace = false;
                        break 2;
                    }
                }
            }

            if ($canPlace) {
                // Carve a small room
                for ($y = $ry; $y < $ry + 3; $y++) {
                    for ($x = $rx; $x < $rx + 3; $x++) {
                        $map->setTile($x, $y, Tile::TYPE_EMPTY);
                    }
                }

                // Place treasure in the center
                $roomConfigs = $this->configLoader->getRoomConfigs();
                $map->setTile($rx + 1, $ry + 1, Tile::TYPE_TREASURE, false, $this->getRandomDescription($roomConfigs, 'treasure'));
                return;
            }
        }
    }

    private function addMerchantRoom(DungeonMap $map): void
    {
        $maxAttempts = 10;
        for ($i = 0; $i < $maxAttempts; $i++) {
            $rx = random_int(1, $map->width - 4);
            $ry = random_int(1, $map->height - 4);

            $canPlace = true;
            for ($y = $ry; $y < $ry + 3; $y++) {
                for ($x = $rx; $x < $rx + 3; $x++) {
                    $tile = $map->getTile($x, $y);
                    if ($tile->type !== Tile::TYPE_EMPTY || $map->getMonsterAt($x, $y)) {
                        $canPlace = false;
                        break 2;
                    }
                }
            }

            if ($canPlace) {
                $roomConfigs = $this->configLoader->getRoomConfigs();
                $map->setTile($rx + 1, $ry + 1, Tile::TYPE_MERCHANT, false, $this->getRandomDescription($roomConfigs, 'merchant'));

                // Generate merchant stock: 3 random items, 2 random potions
                $allItemConfigs = $this->configLoader->getItemConfigs();
                $items = array_filter($allItemConfigs, fn(array $it): bool => $it['type'] === 'item');
                $potions = array_filter($allItemConfigs, fn(array $it): bool => $it['type'] === 'potion');

                $stock = [];
                if ($items !== []) {
                    for ($j = 0; $j < 3; $j++) {
                        $item = $this->getRandomItemByWeight($items);
                        if ($item) {
                            $item['level'] = $map->level;
                            // Add price
                            $item['price'] = 20 * $map->level + random_int(0, 10);
                            $stock[] = $item;
                        }
                    }
                }

                if ($potions !== []) {
                    for ($j = 0; $j < 2; $j++) {
                        $potion = $this->getRandomItemByWeight($potions);
                        if ($potion) {
                            $potion['level'] = $map->level;
                            $potion['price'] = 10 * $map->level + random_int(0, 5);
                            $stock[] = $potion;
                        }
                    }
                }

                $map->merchantStock = $stock;
                return;
            }
        }
    }

    /**
     * @param array<string, array<string, mixed>> $pool
     * @return array<string, mixed>|null
     */
    private function getRandomItemByWeight(array $pool): ?array
    {
        if ($pool === []) {
            return null;
        }

        $totalWeight = 0;
        foreach ($pool as $item) {
            $totalWeight += ($item['drop_chance'] ?? 100);
        }

        if ($totalWeight === 0) {
            return null;
        }

        $random = random_int(1, $totalWeight);
        $currentWeight = 0;
        foreach ($pool as $id => $item) {
            $currentWeight += ($item['drop_chance'] ?? 100);
            if ($random <= $currentWeight) {
                $item['id'] = $id;
                return $item;
            }
        }

        return null;
    }

    /**
     * @param DungeonMap $map
     * @param array<string, mixed> $config
     * @param int $x
     * @param int $y
     * @param int $level
     */
    private function addMonsterToMap(DungeonMap $map, array $config, int $x, int $y, int $level = 1): void
    {
        $lootPool = [];
        $monsterLootPool = $config['loot_pool'] ?? [];

        // Pick 1-2 items from the loot pool based on weight
        $numLoot = random_int(1, 2);
        $pool = [];
        foreach ($monsterLootPool as $itemId) {
            $itemConfig = $this->configLoader->getItemConfig($itemId);
            if ($itemConfig) {
                $pool[$itemId] = $itemConfig;
            }
        }

        for ($i = 0; $i < $numLoot; $i++) {
            $loot = $this->getRandomItemByWeight($pool);
            if ($loot) {
                $loot['level'] = $level;
                $lootPool[] = $loot;
            }
        }

        // Scale stats by level
        $scale = 1 + ($level - 1) * 0.4;
        $hp = (int)($config['hp'] * $scale);
        $attack = (int)($config['attack'] * $scale);
        $defense = (int)($config['defense'] * $scale);

        $monster = new Character(
            $config['name'],
            $hp,
            $hp,
            $attack,
            $defense,
            $config['symbol'],
            $x,
            $y,
            $lootPool,
            [],
            0,
            0,
            0,
            null,
            $level
        );
        $map->addMonster($monster);
    }
}
