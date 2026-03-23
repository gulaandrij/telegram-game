<?php

namespace App\Game\Infrastructure;

use App\Entity\Character;
use App\Entity\DungeonMap;
use App\Entity\Tile;

class MapValidator
{
    public function __construct(private readonly ConfigLoader $configLoader)
    {
    }

    /**
     * Checks if a dungeon map is solvable for a given hero.
     * Uses BFS for pathfinding and simple combat simulation.
     */
    public function isSolvable(DungeonMap $map, Character $hero): bool
    {
        return $this->canReachExit($map, $hero) && !$this->canReachExitWithoutBoss($map);
    }

    private function canReachExit(DungeonMap $map, Character $hero): bool
    {
        // Simple BFS to find the shortest path from entrance to exit
        // Taking into account monsters, HP, level, items, and merchant.

        $entranceTile = $this->findEntrance($map);
        if (!$entranceTile instanceof \App\Entity\Tile) {
            return false;
        }

        $startX = $entranceTile->x;
        $startY = $entranceTile->y;
        $exitTile = $this->findExit($map);
        if (!$exitTile instanceof \App\Entity\Tile) {
            return false;
        }

        $endX = $exitTile->x;
        $endY = $exitTile->y;

        // State: [x, y, currentHp, currentExp, currentLevel, currentGold, inventory, attackBonus, defenseBonus]
        // To keep BFS manageable, we'll simplify inventory to just best bonuses.
        $initialState = [
            'x' => $startX,
            'y' => $startY,
            'hp' => $hero->hp,
            'maxHp' => $hero->maxHp,
            'exp' => $hero->exp,
            'level' => $hero->level,
            'gold' => $hero->gold,
            'atkBonus' => $this->calculateBonus($hero->inventory, 'attack'),
            'defBonus' => $this->calculateBonus($hero->inventory, 'defense'),
            'mana' => $hero->mana,
            'maxMana' => $hero->maxMana,
        ];

        $queue = [$initialState];
        $visited = []; // key: x,y value: bestStateScore (combination of HP, level, and bonuses)

        while (!empty($queue)) {
            $state = array_shift($queue);
            $x = $state['x'];
            $y = $state['y'];

            if ($x === $endX && $y === $endY) {
                return true;
            }

            foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
                $nx = $x + $dx;
                $ny = $y + $dy;

                if ($nx < 0 || $nx >= $map->width || $ny < 0 || $ny >= $map->height) {
                    continue;
                }

                $tile = $map->getTile($nx, $ny);
                if (!$tile || $tile->type === Tile::TYPE_WALL) {
                    continue;
                }

                $nextState = $state;
                $nextState['x'] = $nx;
                $nextState['y'] = $ny;

                // Handle combat
                $monster = $map->getMonsterAt($nx, $ny);
                if ($monster instanceof \App\Entity\Character) {
                    $combatResult = $this->simulateCombat($hero, $nextState, $monster);
                    if ($combatResult['hp'] <= 0) {
                        continue;
                    }

                    $nextState['hp'] = $combatResult['hp'];
                    $nextState['exp'] += $monster->level * 20;
                    $nextState = $this->checkLevelUp($hero->type, $nextState);

                    // Basic looting from monster
                    foreach ($monster->lootPool as $loot) {
                        $nextState = $this->applyLoot($hero->type, $nextState, $loot);
                    }
                }

                // Handle Treasure
                if ($tile->type === Tile::TYPE_TREASURE) {
                    $nextState = $this->applyTreasure($hero, $nextState);
                }

                // Handle Merchant
                if ($tile->type === Tile::TYPE_MERCHANT) {
                    $nextState = $this->applyMerchant($hero, $nextState, $map->merchantStock);
                }

                if ($nextState['hp'] > 0) {
                    $stateKey = sprintf('%s,%s', $nx, $ny);
                    $score = $this->calculateStateScore($nextState);
                    if (!isset($visited[$stateKey]) || $visited[$stateKey] < $score) {
                        $visited[$stateKey] = $score;
                        $queue[] = $nextState;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $inventory
     * @param string $stat
     * @return int
     */
    private function calculateBonus(array $inventory, string $stat): int
    {
        $bonus = 0;
        foreach ($inventory as $item) {
            if (($item['equipped'] ?? false) && isset($item['stats'][$stat])) {
                $bonus += $item['stats'][$stat];
            }
        }

        return $bonus;
    }

    /**
     * @param array<string, mixed> $state
     * @return float
     */
    private function calculateStateScore(array $state): float
    {
        // A simple score to determine if a state is strictly better than another
        return $state['hp'] + $state['level'] * 1000 + $state['atkBonus'] * 100 + $state['defBonus'] * 100 + $state['gold'] * 0.1;
    }

    /**
     * @param string $heroType
     * @param array<string, mixed> $state
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function applyLoot(string $heroType, array $state, array $item): array
    {
        if ($item['type'] === 'gold') {
            $state['gold'] += $item['stats']['amount'] ?? 0;
        } elseif ($item['type'] === 'item') {
            if (!isset($item['classes']) || in_array($heroType, $item['classes'])) {
                // Simplified: always equip if it gives better bonus for its primary stat
                if (isset($item['stats']['attack']) && $item['stats']['attack'] > $state['atkBonus']) {
                    $state['atkBonus'] = $item['stats']['attack'];
                }

                if (isset($item['stats']['defense']) && $item['stats']['defense'] > $state['defBonus']) {
                    $state['defBonus'] = $item['stats']['defense'];
                }
            }
        } elseif ($item['type'] === 'potion') {
            // Simplified: use immediately if HP/Mana is low
            if (isset($item['stats']['hp'])) {
                $state['hp'] = min($state['maxHp'], $state['hp'] + $item['stats']['hp']);
            }

            if (isset($item['stats']['mana'])) {
                $state['mana'] = min($state['maxMana'], $state['mana'] + $item['stats']['mana']);
            }
        }

        return $state;
    }

    /**
     * @param Character $hero
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function applyTreasure(Character $hero, array $state): array
    {
        $allItemConfigs = $this->configLoader->getItemConfigs();
        if ($allItemConfigs === []) {
            return $state;
        }

        // In simulation, we don't know which item it will be, so we pick a random one
        // or for "solvability" we might want to be conservative.
        // Let's just pick one random item that fits the hero class.
        $eligible = array_filter($allItemConfigs, fn(array $it): bool => !isset($it['classes']) || in_array($hero->type, $it['classes']));
        if ($eligible !== []) {
            $item = $eligible[array_rand($eligible)];
            $state = $this->applyLoot($hero->type, $state, $item);
        }

        return $state;
    }

    /**
     * @param Character $hero
     * @param array<string, mixed> $state
     * @param array<int, array<string, mixed>> $stock
     * @return array<string, mixed>
     */
    private function applyMerchant(Character $hero, array $state, array $stock): array
    {
        foreach ($stock as $item) {
            if ($state['gold'] >= $item['price'] && (!isset($item['classes']) || in_array($hero->type, $item['classes']))) {
                // Check if it's better than current
                $isBetter = false;
                if (isset($item['stats']['attack']) && $item['stats']['attack'] > $state['atkBonus']) {
                    $isBetter = true;
                }

                if (isset($item['stats']['defense']) && $item['stats']['defense'] > $state['defBonus']) {
                    $isBetter = true;
                }

                if ($item['type'] === 'potion' && ($state['hp'] < $state['maxHp'] * 0.5 || $state['mana'] < $state['maxMana'] * 0.5)) {
                    $isBetter = true;
                }

                if ($isBetter) {
                    $state['gold'] -= $item['price'];
                    $state = $this->applyLoot($hero->type, $state, $item);
                }
            }
        }

        return $state;
    }

    /**
     * @param string $heroType
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function checkLevelUp(string $heroType, array $state): array
    {
        $expRequired = $state['level'] * 100;
        while ($state['exp'] >= $expRequired) {
            $state['level']++;
            $state['exp'] -= $expRequired;
            $state['maxHp'] += 20;
            $state['hp'] = $state['maxHp'];

            switch ($heroType) {
                case 'warrior':
                    // We need a way to track base stats separately if we want to be exact,
                    // but since we only track bonuses in state, we'll just add to base in simulateCombat.
                    // Actually, let's add a 'baseAtk' and 'baseDef' to state for better accuracy.
                    break;
                case 'mage':
                    $state['maxMana'] += 20;
                    $state['mana'] = $state['maxMana'];
                    break;
            }

            $expRequired = $state['level'] * 100;
        }

        return $state;
    }

    /**
     * @param Character $hero
     * @param array<string, mixed> $state
     * @param Character $monster
     * @return array<string, mixed>
     */
    private function simulateCombat(Character $hero, array $state, Character $monster): array
    {
        // We need base stats for leveling
        $levelDiff = $state['level'] - $hero->level;
        $heroAttack = $hero->attack + $state['atkBonus'];
        $heroDefense = $hero->defense + $state['defBonus'];

        // Apply level up bonuses to base stats (approximate)
        if ($levelDiff > 0) {
            for ($i = 0; $i < $levelDiff; $i++) {
                switch ($hero->type) {
                    case 'warrior': $heroAttack += 3; $heroDefense += 2; break;
                    case 'mage': $heroAttack += 5; break;
                    case 'rogue': $heroAttack += 4; $heroDefense += 1; break;
                    default: $heroAttack += 2; $heroDefense += 1; break;
                }
            }
        }

        $currentHp = $state['hp'];
        $monsterHp = $monster->hp;
        $monsterAttack = $monster->attack;
        $monsterDefense = $monster->defense;

        while ($monsterHp > 0 && $currentHp > 0) {
            $damageToMonster = max(0, $heroAttack - $monsterDefense);
            if ($damageToMonster <= 0) {
                return ['hp' => 0]; // Cannot damage monster
            }

            $monsterHp -= $damageToMonster;

            if ($monsterHp > 0) {
                $damageToHero = max(0, $monsterAttack - $heroDefense);
                $currentHp -= $damageToHero;
            }
        }

        return ['hp' => $currentHp];
    }

    private function canReachExitWithoutBoss(DungeonMap $map): bool
    {
        // BFS to see if there's any path from entrance to exit that does NOT go through a boss ('B')
        $entranceTile = $this->findEntrance($map);
        $exitTile = $this->findExit($map);

        if (!$entranceTile || !$exitTile) {
            return false;
        }

        $queue = [[$entranceTile->x, $entranceTile->y]];
        $visited = [sprintf('%d,%d', $entranceTile->x, $entranceTile->y) => true];

        while (!empty($queue)) {
            $current = array_shift($queue);
            $x = $current[0];
            $y = $current[1];

            if ($x === $exitTile->x && $y === $exitTile->y) {
                return true;
            }

            foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dx, $dy]) {
                $nx = $x + $dx;
                $ny = $y + $dy;

                if ($nx < 0 || $nx >= $map->width || $ny < 0 || $ny >= $map->height) {
                    continue;
                }

                $tile = $map->getTile($nx, $ny);
                if (!$tile || $tile->type === Tile::TYPE_WALL) {
                    continue;
                }

                $monster = $map->getMonsterAt($nx, $ny);
                if ($monster && $monster->symbol === 'B') {
                    continue; // Skip boss tiles
                }

                $stateKey = sprintf('%d,%d', $nx, $ny);
                if (!isset($visited[$stateKey])) {
                    $visited[$stateKey] = true;
                    $queue[] = [$nx, $ny];
                }
            }
        }

        return false;
    }

    private function findEntrance(DungeonMap $map): ?Tile
    {
        for ($y = 0; $y < $map->height; $y++) {
            for ($x = 0; $x < $map->width; $x++) {
                $tile = $map->getTile($x, $y);
                if ($tile && $tile->type === Tile::TYPE_ENTRANCE) {
                    return $tile;
                }
            }
        }

        return null;
    }

    private function findExit(DungeonMap $map): ?Tile
    {
        for ($y = 0; $y < $map->height; $y++) {
            for ($x = 0; $x < $map->width; $x++) {
                $tile = $map->getTile($x, $y);
                if ($tile && $tile->type === Tile::TYPE_EXIT) {
                    return $tile;
                }
            }
        }

        return null;
    }
}
