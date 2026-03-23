<?php

namespace App\Query\Game;

use App\CQRS\Query\QueryHandlerInterface;
use App\Entity\GameSession;
use App\Repository\GameSessionRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class GetGameStateHandler implements QueryHandlerInterface
{
    public function __construct(private GameSessionRepository $gameRepository)
    {
    }

    public function __invoke(GetGameStateQuery $query): ?GameSession
    {
        return $this->gameRepository->find($query->sessionId);
    }
}
