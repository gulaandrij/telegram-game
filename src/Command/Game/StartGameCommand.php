<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandInterface;

final readonly class StartGameCommand implements CommandInterface
{
    public function __construct(
        public string $sessionId,
        public string $heroType,
        public string $username = 'anonymous'
    ) {
    }
}
