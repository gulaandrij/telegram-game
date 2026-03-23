<?php

namespace App\Dto\Telegram;

final readonly class TelegramMessage
{
    public function __construct(
        public int $messageId,
        public TelegramChat $chat,
        public int $date,
        public ?TelegramUser $from = null,
        public ?string $text = null,
        /** @var TelegramEntity[] */
        public array $entities = [],
    ) {
    }

    /**
     * @param array{
     *     message_id: int,
     *     from?: array{
     *         id: int,
     *         is_bot: bool,
     *         first_name: string,
     *         last_name?: string,
     *         username?: string,
     *         language_code?: string,
     *         is_premium?: bool
     *     },
     *     chat: array{
     *         id: int,
     *         first_name?: string,
     *         last_name?: string,
     *         username?: string,
     *         type: string
     *     },
     *     date: int,
     *     text?: string,
     *     entities?: array<int, array{
     *         offset: int,
     *         length: int,
     *         type: string
     *     }>
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            messageId: $data['message_id'],
            chat: TelegramChat::fromArray($data['chat']),
            date: $data['date'],
            from: isset($data['from']) ? TelegramUser::fromArray($data['from']) : null,
            text: $data['text'] ?? null,
            entities: array_map(
                fn(array $entity) => TelegramEntity::fromArray($entity),
                $data['entities'] ?? []
            ),
        );
    }
}
