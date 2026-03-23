<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandHandlerInterface;
use App\Repository\GameSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class DeleteGameHandler implements CommandHandlerInterface
{
    public function __construct(
        private GameSessionRepository $gameRepository,
        private EntityManagerInterface $entityManager
    ) {
    }

    public function __invoke(DeleteGameCommand $command): void
    {
        $session = $this->gameRepository->find($command->sessionId);
        if ($session) {
            $this->gameRepository->remove($session, true);
        }
    }
}
