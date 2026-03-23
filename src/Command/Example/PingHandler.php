<?php

namespace App\Command\Example;

use App\CQRS\Command\CommandHandlerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class PingHandler implements CommandHandlerInterface
{
    public function __invoke(PingCommand $command): void
    {
        // For demonstration purposes, we can log something or perform an action.
        // In a real app, this would modify state (e.g., save to DB).
        error_log(sprintf('Command %s handled with message: %s', $command::class, $command->message));
    }
}
