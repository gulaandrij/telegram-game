<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandInterface;

final readonly class MoveCommand implements CommandInterface
{
    public function __construct(
        public string $sessionId,
        public int $dx,
        public int $dy
    ) {
    }
}
