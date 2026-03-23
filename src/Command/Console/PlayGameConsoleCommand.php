<?php

namespace App\Command\Console;

use App\CQRS\Bus\CommandBusInterface;
use App\CQRS\Bus\QueryBusInterface;
use App\Command\Game\MerchantActionCommand;
use App\Command\Game\MoveCommand;
use App\Command\Game\StartGameCommand;
use App\Command\Game\UseItemCommand;
use App\Entity\GameSession;
use App\Entity\Tile;
use App\Query\Game\GetGameStateQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;

#[AsCommand(
    name: 'app:play',
    description: 'Play the rogue-like game'
)]
class PlayGameConsoleCommand extends Command
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        /** @var QuestionHelper $helper */
        $helper = $this->getHelper('question');

        $usernameQuestion = new Question('Enter your username [anonymous]: ', 'anonymous');
        $username = $helper->ask($input, $output, $usernameQuestion);

        $choiceQuestion = new ChoiceQuestion(
            'Select your hero:',
            ['warrior', 'mage', 'rogue'],
            0
        );
        $heroType = $helper->ask($input, $output, $choiceQuestion);

        $sessionId = uniqid('game_', true);
        $this->commandBus->dispatch(new StartGameCommand($sessionId, $heroType, $username));

        while (true) {
            $session = $this->queryBus->ask(new GetGameStateQuery($sessionId));
            if (!$session instanceof GameSession) {
                $output->writeln('<error>Failed to load game state.</error>');
                return Command::FAILURE;
            }

            $this->renderGame($output, $session);

            if ($session->isFinished) {
                break;
            }

            $moveQuestion = new Question('Move (WASD), U [idx] use, B [idx] buy, S [idx] sell, Q quit: ');
            $inputStr = strtolower(trim((string)$helper->ask($input, $output, $moveQuestion)));

            if ($inputStr === 'q') {
                break;
            }

            if (str_starts_with($inputStr, 'u ')) {
                $itemIndex = (int)substr($inputStr, 2);
                $this->commandBus->dispatch(new UseItemCommand($sessionId, $itemIndex));
                continue;
            }

            if (str_starts_with($inputStr, 'b ')) {
                $itemIndex = (int)substr($inputStr, 2);
                $this->commandBus->dispatch(new MerchantActionCommand($sessionId, MerchantActionCommand::ACTION_BUY, $itemIndex));
                continue;
            }

            if (str_starts_with($inputStr, 's ')) {
                $itemIndex = (int)substr($inputStr, 2);
                $this->commandBus->dispatch(new MerchantActionCommand($sessionId, MerchantActionCommand::ACTION_SELL, $itemIndex));
                continue;
            }

            $move = $inputStr;
            $dx = 0;
            $dy = 0;
            switch ($move) {
                case 'w': $dy = -1; break;
                case 's': $dy = 1; break;
                case 'a': $dx = -1; break;
                case 'd': $dx = 1; break;
                default: continue 2;
            }

            $this->commandBus->dispatch(new MoveCommand($sessionId, $dx, $dy));
        }

        return Command::SUCCESS;
    }

    private function renderGame(OutputInterface $output, GameSession $session): void
    {
        $output->write("\033\143"); // Clear screen

        $output->writeln(sprintf("Level: <info>%d</info> | Map: <info>%d</info> | Hero: <info>%s</info> (HP: %d/%d) (Mana: %d/%d) | Exp: %d/%d | Gold: <fg=yellow>%d</>",
            $session->hero->level,
            $session->map->level,
            $session->hero->name,
            $session->hero->hp,
            $session->hero->maxHp,
            $session->hero->mana,
            $session->hero->maxMana,
            $session->hero->exp,
            $session->hero->level * 100,
            $session->hero->gold
        ));
        if ($session->hero->inventory !== []) {
            $inventoryStrings = [];
            foreach ($session->hero->inventory as $index => $item) {
                $statsStr = [];
                foreach ($item['stats'] as $stat => $value) {
                    $statsStr[] = sprintf('%s: %s', $stat, $value);
                }

                $rarity = $item['rarity'] ?? 'common';
                $color = match ($rarity) {
                    'rare' => 'blue',
                    'epic' => 'magenta',
                    'legendary' => 'yellow;options=bold',
                    default => 'white',
                };

                $equippedStr = ($item['equipped'] ?? false) ? "<fg=green>[E]</> " : "";
                $inventoryStrings[] = sprintf("[%d] %s<fg=%s>%s</> (%s) - <fg=gray>%s</>", $index, $equippedStr, $color, $item['name'], implode(', ', $statsStr), $item['description'] ?? '');
            }

            $output->writeln(sprintf("Inventory: <comment>%s</comment>", implode(', ', $inventoryStrings)));
        }

        $output->writeln(sprintf("Attack: <info>%d</info> | Defense: <info>%d</info>",
            $session->hero->getEffectiveAttack(),
            $session->hero->getEffectiveDefense()
        ));
        if ($session->hero->type) {
            $output->writeln(sprintf("Class: <info>%s</info>", ucfirst($session->hero->type)));
        }

        $currentTile = $session->map->getTile($session->hero->x, $session->hero->y);
        if ($currentTile && $currentTile->type === Tile::TYPE_MERCHANT) {
            $output->writeln("<fg=yellow;options=bold>--- MERCHANT STOCK ---</>");
            foreach ($session->map->merchantStock as $index => $item) {
                $statsStr = [];
                foreach ($item['stats'] as $stat => $value) {
                    $statsStr[] = sprintf('%s: %s', $stat, $value);
                }

                $rarity = $item['rarity'] ?? 'common';
                $color = match ($rarity) {
                    'rare' => 'blue',
                    'epic' => 'magenta',
                    'legendary' => 'yellow;options=bold',
                    default => 'white',
                };

                $output->writeln(sprintf("[%d] <fg=%s>%s</> (%s) - <fg=yellow>%d gold</>", $index, $color, $item['name'], implode(', ', $statsStr), $item['price']));
                $output->writeln(sprintf("    <fg=gray>%s</>", $item['description'] ?? ''));
            }

            $output->writeln("<fg=yellow;options=bold>-----------------------</>");
        }

        $output->writeln("");

        for ($y = 0; $y < $session->map->height; $y++) {
            for ($x = 0; $x < $session->map->width; $x++) {
                $tile = $session->map->getTile($x, $y);
                if (!$tile || !$tile->visited) {
                    $output->write('  ');
                    continue;
                }

                $monster = $session->map->getMonsterAt($x, $y);
                if ($session->hero->x === $x && $session->hero->y === $y) {
                    $output->write('<fg=yellow;options=bold>' . $session->hero->symbol . '</> ');
                } elseif ($monster instanceof \App\Entity\Character) {
                    $output->write('<fg=red>' . $monster->symbol . '</> ');
                } else {
                    $symbol = $tile->type;
                    if ($symbol === Tile::TYPE_WALL) {
                        $output->write('<fg=gray>#</> ');
                    } elseif ($symbol === Tile::TYPE_EXIT) {
                        $output->write('<fg=green;options=bold>X</> ');
                    } elseif ($symbol === Tile::TYPE_ENTRANCE) {
                        $output->write('<fg=blue>E</> ');
                    } elseif ($symbol === Tile::TYPE_TREASURE) {
                        $output->write('<fg=yellow;options=bold>T</> ');
                    } elseif ($symbol === Tile::TYPE_MERCHANT) {
                        $output->write('<fg=yellow;options=bold>M</> ');
                    } else {
                        $output->write('. ');
                    }
                }
            }

            $output->writeln("");
        }

        $output->writeln("");
        $output->writeln("<info>Log:</info>");

        $recentLogs = array_slice($session->log, -5);
        foreach ($recentLogs as $log) {
            $output->writeln("  - " . $log);
        }

        $output->writeln("");
    }
}
