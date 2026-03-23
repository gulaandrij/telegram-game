<?php

namespace App\Command\Telegram;

use App\CQRS\Command\CommandInterface;

final readonly class SetTelegramWebhookCommand implements CommandInterface
{
    public function __construct(
        public string $webhookUrl,
    ) {
    }
}
