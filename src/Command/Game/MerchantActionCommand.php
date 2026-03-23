<?php

namespace App\Command\Game;

use App\CQRS\Command\CommandInterface;

final readonly class MerchantActionCommand implements CommandInterface
{
    public const string ACTION_BUY = 'buy';

    public const string ACTION_SELL = 'sell';

    public function __construct(
        public string $sessionId,
        public string $action,
        public int $index
    ) {
    }
}
