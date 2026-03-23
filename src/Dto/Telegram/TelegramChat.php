<?php

namespace App\Dto\Telegram;

final readonly class TelegramChat
{
    public function __construct(
        public int $id,
        public string $type,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $username = null,
    ) {
    }

    /**
     * @param array{
     *     id: int,
     *     first_name?: string,
     *     last_name?: string,
     *     username?: string,
     *     type: string
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            type: $data['type'],
            firstName: $data['first_name'] ?? null,
            lastName: $data['last_name'] ?? null,
            username: $data['username'] ?? null,
        );
    }
}
