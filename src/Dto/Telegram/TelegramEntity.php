<?php

namespace App\Dto\Telegram;

final readonly class TelegramEntity
{
    public function __construct(
        public int $offset,
        public int $length,
        public string $type,
    ) {
    }

    /**
     * @param array{
     *     offset: int,
     *     length: int,
     *     type: string
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            offset: $data['offset'],
            length: $data['length'],
            type: $data['type'],
        );
    }
}
