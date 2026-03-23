<?php

namespace App\Service;

use App\CQRS\Bus\CommandBusInterface;
use App\CQRS\Bus\QueryBusInterface;
use App\Command\Game\DeleteGameCommand;
use App\Command\Game\MerchantActionCommand;
use App\Command\Game\MoveCommand;
use App\Command\Game\StartGameCommand;
use App\Command\Game\UseItemCommand;
use App\Entity\GameSession;
use App\Entity\Tile;
use App\Query\Game\GetGameStateQuery;

class TelegramGameService
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus,
        private readonly TelegramNotifier $telegramNotifier
    ) {
    }

    public function handleInput(string $chatId, string $username, string $text): void
    {
        $sessionId = 'tg_' . $chatId;

        if (strtolower($text) === '/newgame') {
            $this->commandBus->dispatch(new DeleteGameCommand($sessionId));
            $this->telegramNotifier->notify($chatId, "Previous game cleared. Select your hero:", [
                ['warrior', 'mage', 'rogue']
            ]);
            return;
        }

        $session = $this->queryBus->ask(new GetGameStateQuery($sessionId));

        if (!$session instanceof GameSession) {
            if ($text === 'warrior' || $text === 'mage' || $text === 'rogue') {
                $this->commandBus->dispatch(new StartGameCommand($sessionId, $text, $username));
                $this->renderState($chatId, $sessionId);
            } else {
                $this->telegramNotifier->notify($chatId, "Select your hero:", [
                    ['warrior', 'mage', 'rogue']
                ]);
            }
            return;
        }

        if ($session->isFinished) {
            $this->telegramNotifier->notify($chatId, "Game Over! Type /start to play again.");
            return;
        }

        $processed = true;
        switch (strtolower($text)) {
            case 'up':
            case 'w':
                $this->commandBus->dispatch(new MoveCommand($sessionId, 0, -1));
                break;
            case 'down':
            case 's':
                $this->commandBus->dispatch(new MoveCommand($sessionId, 0, 1));
                break;
            case 'left':
            case 'a':
                $this->commandBus->dispatch(new MoveCommand($sessionId, -1, 0));
                break;
            case 'right':
            case 'd':
                $this->commandBus->dispatch(new MoveCommand($sessionId, 1, 0));
                break;
            default:
                if (str_starts_with($text, 'use ')) {
                    $index = (int)substr($text, 4);
                    $this->commandBus->dispatch(new UseItemCommand($sessionId, $index));
                } elseif (str_starts_with($text, 'buy ')) {
                    $index = (int)substr($text, 4);
                    $this->commandBus->dispatch(new MerchantActionCommand($sessionId, MerchantActionCommand::ACTION_BUY, $index));
                } elseif (str_starts_with($text, 'sell ')) {
                    $index = (int)substr($text, 5);
                    $this->commandBus->dispatch(new MerchantActionCommand($sessionId, MerchantActionCommand::ACTION_SELL, $index));
                } else {
                    $processed = false;
                }
                break;
        }

        if ($processed) {
            $this->renderState($chatId, $sessionId);
        } else {
            $this->telegramNotifier->notify($chatId, "Unknown command. Use buttons or type 'use [idx]', 'buy [idx]', 'sell [idx]'.");
        }
    }

    public function renderState(string $chatId, string $sessionId): void
    {
        $session = $this->queryBus->ask(new GetGameStateQuery($sessionId));
        if (!$session instanceof GameSession) {
            $this->telegramNotifier->notify($chatId, "Failed to load game state.");
            return;
        }

        $message = $this->formatGameView($session);
        $keyboard = $this->getGameKeyboard($session);

        $this->telegramNotifier->notify($chatId, $message, $keyboard);
    }

    private function formatGameView(GameSession $session): string
    {
        $hero = $session->hero;
        $map = $session->map;

        $viewportRadius = 3; // 7x7 viewport
        $startX = max(0, $hero->x - $viewportRadius);
        $endX = min($map->width - 1, $hero->x + $viewportRadius);
        $startY = max(0, $hero->y - $viewportRadius);
        $endY = min($map->height - 1, $hero->y + $viewportRadius);

        $emojiMap = [
            Tile::TYPE_EMPTY => '⬜',
            Tile::TYPE_WALL => '⬛',
            Tile::TYPE_ENTRANCE => '🚪',
            Tile::TYPE_EXIT => '🏁',
            Tile::TYPE_TREASURE => '💰',
            Tile::TYPE_MERCHANT => '🛒',
            'player' => '👤',
            'monster' => '👹',
            'hidden' => '🌑',
        ];

        $view = "";
        for ($y = $startY; $y <= $endY; $y++) {
            for ($x = $startX; $x <= $endX; $x++) {
                if ($hero->x === $x && $hero->y === $y) {
                    $view .= $emojiMap['player'];
                    continue;
                }

                $tile = $map->getTile($x, $y);
                if (!$tile || !$tile->visited) {
                    $view .= $emojiMap['hidden'];
                    continue;
                }

                $monster = $map->getMonsterAt($x, $y);
                if ($monster) {
                    $view .= $emojiMap['monster'];
                    continue;
                }

                $view .= $emojiMap[$tile->type] ?? $tile->type;
            }
            $view .= "\n";
        }
        $view .= "\n";

        $view .= sprintf(
            "<b>%s</b> (Lvl %d %s)\nHP: %d/%d | Mana: %d/%d | Gold: %d\nAtk: %d | Def: %d | Exp: %d\n",
            $hero->name, $hero->level, $hero->type,
            $hero->hp, $hero->maxHp, $hero->mana, $hero->getEffectiveMaxMana(), $hero->gold,
            $hero->getEffectiveAttack(), $hero->getEffectiveDefense(), $hero->exp
        );

        if (!empty($hero->inventory)) {
            $view .= "\n<b>Inventory:</b>\n";
            foreach ($hero->inventory as $idx => $item) {
                $view .= sprintf("%d. %s%s\n", $idx, $item['name'], ($item['equipped'] ?? false) ? " (E)" : "");
            }
        }

        $currentTile = $map->getTile($hero->x, $hero->y);
        if ($currentTile && $currentTile->type === Tile::TYPE_MERCHANT) {
            $view .= "\n<b>Merchant Stock:</b>\n";
            foreach ($map->merchantStock as $idx => $item) {
                $view .= sprintf("%d. %s (%d gold)\n", $idx, $item['name'], $item['price']);
            }
        }

        if (!empty($session->log)) {
            $view .= "\n<b>Log:</b>\n";
            $recentLog = array_slice($session->log, -3);
            foreach ($recentLog as $log) {
                $view .= "<i> " . htmlspecialchars($log, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</i>\n";
            }
        }

        if ($session->isFinished) {
            $view .= "\n" . ($session->isWon ? "🏆 <b>YOU WON!</b>" : "💀 <b>GAME OVER</b>");
        }

        return $view;
    }

    private function getGameKeyboard(GameSession $session): array
    {
        if ($session->isFinished) {
            return [['/start', '/newgame']];
        }

        $keyboard = [
            ['Up'],
            ['Left', 'Down', 'Right'],
            ['/newgame'],
        ];

        $hero = $session->hero;
        $map = $session->map;
        $currentTile = $map->getTile($hero->x, $hero->y);

        if ($currentTile && $currentTile->type === Tile::TYPE_MERCHANT) {
            $row = [];
            foreach ($map->merchantStock as $idx => $item) {
                $row[] = "buy $idx";
            }
            if ($row) {
                $keyboard[] = $row;
            }
        }

        if (!empty($hero->inventory)) {
            $row = [];
            foreach ($hero->inventory as $idx => $item) {
                $row[] = "use $idx";
            }
            if ($row) {
                $keyboard[] = $row;
            }
        }

        return $keyboard;
    }
}
