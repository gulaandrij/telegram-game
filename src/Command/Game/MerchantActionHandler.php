<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandHandlerInterface;
use App\Service\GameEngine;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class MerchantActionHandler implements CommandHandlerInterface
{
    public function __construct(private GameEngine $gameEngine)
    {
    }

    public function __invoke(MerchantActionCommand $command): void
    {
        if ($command->action === MerchantActionCommand::ACTION_BUY) {
            $this->gameEngine->buyItem($command->sessionId, $command->index);
        } elseif ($command->action === MerchantActionCommand::ACTION_SELL) {
            $this->gameEngine->sellItem($command->sessionId, $command->index);
        }
    }
}
