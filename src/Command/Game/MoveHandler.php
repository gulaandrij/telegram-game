<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandHandlerInterface;
use App\Service\GameEngine;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class MoveHandler implements CommandHandlerInterface
{
    public function __construct(private GameEngine $gameEngine)
    {
    }

    public function __invoke(MoveCommand $command): void
    {
        $this->gameEngine->moveHero($command->sessionId, $command->dx, $command->dy);
    }
}
