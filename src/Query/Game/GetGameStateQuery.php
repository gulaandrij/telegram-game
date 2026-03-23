<?php

namespace App\Query\Game;

use App\CQRS\Query\QueryInterface;

final readonly class GetGameStateQuery implements QueryInterface
{
    public function __construct(public string $sessionId)
    {
    }
}
