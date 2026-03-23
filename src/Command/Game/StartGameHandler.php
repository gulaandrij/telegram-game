<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandHandlerInterface;
use App\Service\GameEngine;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class StartGameHandler implements CommandHandlerInterface
{
    public function __construct(private GameEngine $gameEngine)
    {
    }

    public function __invoke(StartGameCommand $command): void
    {
        $this->gameEngine->startNewGame($command->sessionId, $command->heroType, $command->username);
    }
}
