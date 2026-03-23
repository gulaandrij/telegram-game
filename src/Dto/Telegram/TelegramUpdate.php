<?php

namespace App\Dto\Telegram;

final readonly class TelegramUpdate
{
    public function __construct(
        public int $updateId,
        public ?TelegramMessage $message = null,
    ) {
    }

    /**
     * @param array{
     *     update_id: int,
     *     message?: array{
     *         message_id: int,
     *         from?: array{
     *             id: int,
     *             is_bot: bool,
     *             first_name: string,
     *             last_name?: string,
     *             username?: string,
     *             language_code?: string,
     *             is_premium?: bool
     *         },
     *         chat: array{
     *             id: int,
     *             first_name?: string,
     *             last_name?: string,
     *             username?: string,
     *             type: string
     *         },
     *         date: int,
     *         text?: string,
     *         entities?: array<int, array{
     *             offset: int,
     *             length: int,
     *             type: string
     *         }>
     *     }
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            updateId: $data['update_id'],
            message: isset($data['message']) ? TelegramMessage::fromArray($data['message']) : null,
        );
    }
}
