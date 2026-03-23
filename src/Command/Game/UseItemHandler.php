<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandHandlerInterface;
use App\Service\GameEngine;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class UseItemHandler implements CommandHandlerInterface
{
    public function __construct(private GameEngine $gameEngine)
    {
    }

    public function __invoke(UseItemCommand $command): void
    {
        $this->gameEngine->useItem($command->sessionId, $command->itemIndex);
    }
}
