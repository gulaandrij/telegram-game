<?php

namespace App\Command\Example;

use App\CQRS\Command\CommandHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class AsyncPingHandler implements CommandHandlerInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(AsyncPingCommand $command): void
    {
        $this->logger->info(sprintf('Async Command %s handled with message: %s', $command::class, $command->message));
    }
}
