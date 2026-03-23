<?php

namespace App\Dto\Telegram;

final readonly class TelegramUser
{
    public function __construct(
        public int $id,
        public bool $isBot,
        public string $firstName,
        public ?string $lastName = null,
        public ?string $username = null,
        public ?string $languageCode = null,
        public ?bool $isPremium = null,
    ) {
    }

    /**
     * @param array{
     *     id: int,
     *     is_bot: bool,
     *     first_name: string,
     *     last_name?: string,
     *     username?: string,
     *     language_code?: string,
     *     is_premium?: bool
     * } $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            isBot: $data['is_bot'],
            firstName: $data['first_name'],
            lastName: $data['last_name'] ?? null,
            username: $data['username'] ?? null,
            languageCode: $data['language_code'] ?? null,
            isPremium: $data['is_premium'] ?? null,
        );
    }
}
