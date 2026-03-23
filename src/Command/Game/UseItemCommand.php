<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandInterface;

final readonly class UseItemCommand implements CommandInterface
{
    public function __construct(
        public string $sessionId,
        public int $itemIndex
    ) {
    }
}
