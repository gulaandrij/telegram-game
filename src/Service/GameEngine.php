<?php

namespace App\Service;

use App\Entity\Character;
use App\Entity\GameSession;
use App\Entity\Tile;
use App\Entity\User;
use App\Game\Infrastructure\ConfigLoader;
use App\Game\Infrastructure\DungeonGenerator;
use App\Repository\GameSessionRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

class GameEngine
{
    public function __construct(
        private readonly ConfigLoader $configLoader,
        private readonly DungeonGenerator $dungeonGenerator,
        private readonly GameSessionRepository $gameRepository,
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TelegramNotifier $notifier
    ) {
    }

    public function startNewGame(string $sessionId, string $heroType, string $username = 'anonymous'): GameSession
    {
        $heroConfig = $this->configLoader->getHeroConfig($heroType);
        if (!$heroConfig) {
            throw new \InvalidArgumentException("Invalid hero type: " . $heroType);
        }

        $user = $this->userRepository->findOneByUsername($username);
        if (!$user instanceof \App\Entity\User) {
            $user = new User($username);
            $this->userRepository->save($user);
        }

        $hero = new Character(
            $heroConfig['name'],
            $heroConfig['hp'],
            $heroConfig['hp'],
            $heroConfig['attack'],
            $heroConfig['defense'],
            $heroConfig['symbol'],
            1,
            1,
            [],
            [],
            $user->gold,
            $heroConfig['mana'] ?? 0,
            $heroConfig['mana'] ?? 0,
            $heroConfig['type'] ?? $heroType
        );

        $map = $this->dungeonGenerator->generate(30, 10, $hero);
        $this->updateVision($map, $hero->x, $hero->y);
        $session = new GameSession($sessionId, $hero, $map, [], false, false, $username);
        $session->addLog("Game started as " . $hero->name);
        $this->notifier->notify($user, "Game started as " . $hero->name);

        $entrance = $map->getTile($hero->x, $hero->y);
        if ($entrance?->description) {
            $session->addLog($entrance->description);
        }

        $this->gameRepository->save($session);
        $this->entityManager->flush();

        return $session;
    }

    public function moveHero(string $sessionId, int $dx, int $dy): GameSession
    {
        $session = $this->gameRepository->find($sessionId);
        if (!$session || $session->isFinished) {
            throw new \RuntimeException("Game session not found or finished.");
        }

        $newX = $session->hero->x + $dx;
        $newY = $session->hero->y + $dy;

        // Check if moving off merchant
        $currentTile = $session->map->getTile($session->hero->x, $session->hero->y);
        if ($currentTile && $currentTile->type === Tile::TYPE_MERCHANT && ($dx !== 0 || $dy !== 0)) {
            $currentTile->type = Tile::TYPE_EMPTY;
            $session->addLog("The merchant has left.");
        }

        $monster = $session->map->getMonsterAt($newX, $newY);
        if ($monster) {
            $this->combat($session, $session->hero, $monster);
            if (!$monster->isAlive() && $session->hero->isAlive()) {
                $session->hero->x = $newX;
                $session->hero->y = $newY;
                $this->updateVision($session->map, $newX, $newY);
            }
        } elseif ($session->map->isPassable($newX, $newY)) {
            $session->hero->x = $newX;
            $session->hero->y = $newY;
            $this->updateVision($session->map, $newX, $newY);
            $tile = $session->map->getTile($newX, $newY);

            if ($tile?->description) {
                $session->addLog($tile->description);
            }

            if ($tile->type === Tile::TYPE_EXIT) {
                $currentLevel = $session->map->level;
                $session->addLog(sprintf("You found the exit to level %d!", $currentLevel + 1));

                // Save current map to ensure it persists before clearing/replacing if necessary
                // but actually we just want to replace the map with a new one
                $newMap = $this->dungeonGenerator->generate(10, 10, $session->hero, $currentLevel + 1);
                $session->map = $newMap;

                // Place hero at entrance of new map
                $entrance = $this->findEntrance($newMap);
                if ($entrance instanceof \App\Entity\Tile) {
                    $session->hero->x = $entrance->x;
                    $session->hero->y = $entrance->y;
                }

                $this->updateVision($session->map, $session->hero->x, $session->hero->y);
            } elseif ($tile->type === Tile::TYPE_TREASURE) {
                $this->lootFromTreasure($session, $session->hero);
                $tile->type = Tile::TYPE_EMPTY;
            } elseif ($tile->type === Tile::TYPE_MERCHANT) {
                $session->addLog("You met a merchant! You can buy (B [index]) or sell (S [index]) items.");
            }
        } else {
            $session->addLog("You bumped into a wall.");
        }

        if ($session->hero->hp <= 0) {
            $session->isFinished = true;
            $session->addLog("You died...");
            if ($session->username) {
                $user = $this->userRepository->findOneByUsername($session->username);
                if ($user) {
                    $this->notifier->notify($user, sprintf("You died at level %d on map %d.", $session->hero->level, $session->map->level));
                }
            }
            $this->persistPersistentData($session);
        }

        $this->gameRepository->save($session);
        $this->entityManager->flush();

        return $session;
    }

    private function persistPersistentData(GameSession $session): void
    {
        if (!$session->username) {
            return;
        }

        $user = $this->userRepository->findOneByUsername($session->username);
        if ($user instanceof \App\Entity\User) {
            $user->gold = $session->hero->gold;
            $this->userRepository->save($user);
        }
    }

    public function buyItem(string $sessionId, int $index): GameSession
    {
        $session = $this->gameRepository->find($sessionId);
        if (!$session || $session->isFinished) {
            throw new \RuntimeException("Game session not found or finished.");
        }

        $tile = $session->map->getTile($session->hero->x, $session->hero->y);
        if ($tile->type !== Tile::TYPE_MERCHANT) {
            $session->addLog("You are not at a merchant.");
            return $this->saveAndFlush($session);
        }

        $stock = $session->map->merchantStock;
        if (!isset($stock[$index])) {
            $session->addLog("Invalid item index.");
            return $this->saveAndFlush($session);
        }

        $item = $stock[$index];
        if ($session->hero->gold < $item['price']) {
            $session->addLog(sprintf("Not enough gold for %s.", $item['name']));
            return $this->saveAndFlush($session);
        }

        $session->hero->gold -= $item['price'];
        $session->hero->inventory[] = $item;
        $session->addLog(sprintf("Bought %s for %d gold. %s", $item['name'], $item['price'], $item['description'] ?? ''));

        // Item goes away after buy? Or stock persists?
        // "add merchant room... it will go away after first visit"
        // Wait, if it goes away after FIRST visit, maybe I should change the tile after moving away from it or after some actions.
        // Actually the prompt says "it will go away after first visit".
        // Let's interpret it as: when the hero moves OFF the merchant tile, it becomes empty.
        // Or after one buy/sell session?
        // Let's make it change to empty once hero moves off it IF they have interacted or just visited.
        // For now, let's keep it until they move away.

        $this->gameRepository->save($session);
        $this->entityManager->flush();
        return $session;
    }

    public function sellItem(string $sessionId, int $index): GameSession
    {
        $session = $this->gameRepository->find($sessionId);
        if (!$session || $session->isFinished) {
            throw new \RuntimeException("Game session not found or finished.");
        }

        $tile = $session->map->getTile($session->hero->x, $session->hero->y);
        if ($tile->type !== Tile::TYPE_MERCHANT) {
            $session->addLog("You are not at a merchant.");
            return $this->saveAndFlush($session);
        }

        if (!isset($session->hero->inventory[$index])) {
            $session->addLog("Invalid item index.");
            return $this->saveAndFlush($session);
        }

        $item = $session->hero->inventory[$index];
        $sellPrice = (int)(($item['price'] ?? (10 * ($item['level'] ?? 1))) * 0.5);

        $session->hero->gold += $sellPrice;
        $session->addLog(sprintf("Sold %s for %d gold.", $item['name'], $sellPrice));
        array_splice($session->hero->inventory, $index, 1);

        $this->gameRepository->save($session);
        $this->entityManager->flush();
        return $session;
    }

    private function saveAndFlush(GameSession $session): GameSession
    {
        $this->gameRepository->save($session);
        $this->entityManager->flush();
        return $session;
    }

    private function findEntrance(\App\Entity\DungeonMap $map): ?Tile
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

    public function useItem(string $sessionId, int $itemIndex): GameSession
    {
        $session = $this->gameRepository->find($sessionId);
        if (!$session || $session->isFinished) {
            throw new \RuntimeException("Game session not found or finished.");
        }

        if (!isset($session->hero->inventory[$itemIndex])) {
            throw new \InvalidArgumentException("Invalid item index.");
        }

        $item = $session->hero->inventory[$itemIndex];

        if ($item['type'] === 'potion') {
            if (isset($item['stats']['hp'])) {
                $heal = $item['stats']['hp'];
                $session->hero->hp = min($session->hero->maxHp, $session->hero->hp + $heal);
                $session->addLog(sprintf("Used %s: healed for %d HP.", $item['name'], $heal));
            }

            if (isset($item['stats']['mana'])) {
                $mana = $item['stats']['mana'];
                $session->hero->mana = min($session->hero->maxMana, $session->hero->mana + $mana);
                $session->addLog(sprintf("Used %s: restored %d mana.", $item['name'], $mana));
            }

            // Remove potion after use
            array_splice($session->hero->inventory, $itemIndex, 1);
        } elseif ($item['type'] === 'item') {
            if (isset($item['classes']) && !in_array($session->hero->type, $item['classes'])) {
                $session->addLog(sprintf("Your class (%s) cannot equip %s.", $session->hero->type, $item['name']));
            } else {
                $isEquipping = !($item['equipped'] ?? false);
                if ($isEquipping) {
                    $slot = $item['slot'] ?? 'none';
                    $handsNeeded = $item['hands'] ?? 0;

                    // Count already equipped items in this slot
                    $equippedInSlot = 0;
                    $equippedHands = 0;
                    foreach ($session->hero->inventory as $invItem) {
                        if ($invItem['equipped'] ?? false) {
                            if (($invItem['slot'] ?? '') === $slot) {
                                $equippedInSlot++;
                            }
                            if (($invItem['slot'] ?? '') === 'hand') {
                                $equippedHands += ($invItem['hands'] ?? 1);
                            }
                        }
                    }

                    $canEquip = true;
                    if ($slot === 'hand') {
                        if ($equippedHands + $handsNeeded > 2) {
                            $session->addLog("You don't have enough free hands to equip this.");
                            $canEquip = false;
                        }
                    } elseif ($slot === 'ring') {
                        if ($equippedInSlot >= 2) {
                            $session->addLog("You can only equip 2 rings.");
                            $canEquip = false;
                        }
                    } elseif ($slot !== 'none') {
                        if ($equippedInSlot >= 1) {
                            $session->addLog(sprintf("You already have an item equipped in the %s slot.", $slot));
                            $canEquip = false;
                        }
                    }

                    if ($canEquip) {
                        $session->hero->inventory[$itemIndex]['equipped'] = true;
                        $session->addLog(sprintf("Equipped %s.", $item['name']));
                    }
                } else {
                    $session->hero->inventory[$itemIndex]['equipped'] = false;
                    $session->addLog(sprintf("Unequipped %s.", $item['name']));
                }
            }
        } else {
            $session->addLog(sprintf("Cannot use %s.", $item['name']));
        }

        $this->gameRepository->save($session);
        $this->entityManager->flush();

        return $session;
    }

    private function combat(GameSession $session, Character $attacker, Character $defender): void
    {
        while ($attacker->isAlive() && $defender->isAlive()) {
            // Hero attacks monster
            $damage = $attacker->getEffectiveAttack();
            $defender->takeDamage($damage);
            $session->addLog(sprintf("%s attacks %s for %d damage. (%s HP left: %d/%d)",
                $attacker->name,
                $defender->name,
                max(0, $damage - $defender->getEffectiveDefense()),
                $defender->name,
                $defender->hp,
                $defender->maxHp
            ));

            if ($defender->isAlive()) {
                // Monster attacks hero
                $damage = $defender->getEffectiveAttack();
                $attacker->takeDamage($damage);
                $session->addLog(sprintf("%s attacks %s for %d damage.", $defender->name, $attacker->name, max(0, $damage - $attacker->getEffectiveDefense())));
            } else {
                $session->addLog(sprintf("%s is defeated!", $defender->name));
                $this->grantExp($session, $attacker, $defender);
                $this->loot($session, $attacker, $defender);
            }
        }
    }

    private function grantExp(GameSession $session, Character $hero, Character $monster): void
    {
        $expGained = $monster->level * 20;
        $hero->exp += $expGained;
        $session->addLog(sprintf("You gained %d experience!", $expGained));

        $this->checkLevelUp($session, $hero);
    }

    private function checkLevelUp(GameSession $session, Character $hero): void
    {
        $expRequired = $hero->level * 100;
        if ($hero->exp >= $expRequired) {
            $hero->level++;
            $hero->exp -= $expRequired;
            $session->addLog(sprintf("LEVEL UP! You are now level %d!", $hero->level));
            if ($session->username) {
                $user = $this->userRepository->findOneByUsername($session->username);
                if ($user) {
                    $this->notifier->notify($user, sprintf("LEVEL UP! You are now level %d!", $hero->level));
                }
            }

            // Increase main class param
            $this->applyLevelUpBonus($session, $hero);

            // Heal on level up
            $hero->maxHp += 20;
            $hero->hp = $hero->maxHp;
            if ($hero->maxMana > 0) {
                $hero->maxMana += 10;
                $hero->mana = $hero->maxMana;
            }

            // Recursive check in case they gained enough for multiple levels
            $this->checkLevelUp($session, $hero);
        }
    }

    private function applyLevelUpBonus(GameSession $session, Character $hero): void
    {
        switch ($hero->type) {
            case 'warrior':
                $hero->attack += 3;
                $hero->defense += 2;
                $session->addLog("Your strength increases! (+3 Attack, +2 Defense)");
                break;
            case 'mage':
                $hero->attack += 5;
                $hero->maxMana += 20;
                $hero->mana = $hero->maxMana;
                $session->addLog("Your magic power grows! (+5 Attack, +20 Max Mana)");
                break;
            case 'rogue':
                $hero->attack += 4;
                $hero->defense += 1;
                $session->addLog("Your agility improves! (+4 Attack, +1 Defense)");
                break;
            default:
                $hero->attack += 2;
                $hero->defense += 1;
                $session->addLog("You feel stronger! (+2 Attack, +1 Defense)");
        }
    }

    private function loot(GameSession $session, Character $hero, Character $monster): void
    {
        if ($monster->lootPool === []) {
            return;
        }

        $item = $monster->lootPool[random_int(0, count($monster->lootPool) - 1)];

        if ($item['type'] === 'gold') {
            $amount = $item['stats']['amount'] ?? 0;
            $hero->gold += $amount;
            $session->addLog(sprintf("You looted: %d gold", $amount));
        } else {
            $hero->inventory[] = $item;
            $session->addLog(sprintf("You looted: %s - %s", $item['name'], $item['description'] ?? 'No description.'));
        }
    }

    private function lootFromTreasure(GameSession $session, Character $hero): void
    {
        $allItemConfigs = $this->configLoader->getItemConfigs();
        $classSpecificItems = [];

        foreach ($allItemConfigs as $id => $item) {
            // Check if item is an actual equipment (type 'item') and has class restrictions
            // and if the hero's class is in that list.
            if (($item['type'] ?? '') === 'item' && (!isset($item['classes']) || in_array($hero->type, $item['classes']))) {
                $item['id'] = $id;
                $classSpecificItems[] = $item;
            }
        }

        if ($classSpecificItems === []) {
            $session->addLog("You found an empty treasure chest...");
            return;
        }

        $totalWeight = 0;
        foreach ($classSpecificItems as $item) {
            $totalWeight += ($item['drop_chance'] ?? 100);
        }

        $item = null;
        if ($totalWeight > 0) {
            $random = random_int(1, $totalWeight);
            $currentWeight = 0;
            foreach ($classSpecificItems as $cfg) {
                $currentWeight += ($cfg['drop_chance'] ?? 100);
                if ($random <= $currentWeight) {
                    $item = $cfg;
                    break;
                }
            }
        } else {
            $item = $classSpecificItems[random_int(0, count($classSpecificItems) - 1)];
        }

        if ($item) {
            $hero->inventory[] = $item;
            $session->addLog(sprintf("You found a treasure: %s! %s", $item['name'], $item['description'] ?? ''));
        }
    }

    private function updateVision(\App\Entity\DungeonMap $map, int $x, int $y): void
    {
        for ($dy = -1; $dy <= 1; $dy++) {
            for ($dx = -1; $dx <= 1; $dx++) {
                $tx = $x + $dx;
                $ty = $y + $dy;
                if ($tx >= 0 && $tx < $map->width && $ty >= 0 && $ty < $map->height) {
                    $tile = $map->getTile($tx, $ty);
                    if ($tile instanceof \App\Entity\Tile) {
                        $tile->visited = true;
                    }
                }
            }
        }
    }
}
