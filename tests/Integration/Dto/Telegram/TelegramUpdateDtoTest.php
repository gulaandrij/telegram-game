<?php

namespace App\Tests\Integration\Dto\Telegram;

use App\Dto\Telegram\TelegramUpdate;
use PHPUnit\Framework\TestCase;

class TelegramUpdateDtoTest extends TestCase
{
    public function testFromArray(): void
    {
        $payload = [
            "update_id" => 538124700,
            "message" => [
                "message_id" => 1,
                "from" => [
                    "id" => 325487340,
                    "is_bot" => false,
                    "first_name" => "Andrew",
                    "last_name" => "Gula",
                    "username" => "lavulator",
                    "language_code" => "en",
                    "is_premium" => true
                ],
                "chat" => [
                    "id" => 325487340,
                    "first_name" => "Andrew",
                    "last_name" => "Gula",
                    "username" => "lavulator",
                    "type" => "private"
                ],
                "date" => 1772339523,
                "text" => "/start",
                "entities" => [
                    [
                        "offset" => 0,
                        "length" => 6,
                        "type" => "bot_command"
                    ]
                ]
            ]
        ];

        $update = TelegramUpdate::fromArray($payload);

        $this->assertEquals(538124700, $update->updateId);
        $this->assertNotNull($update->message);
        $this->assertEquals(1, $update->message->messageId);
        $this->assertEquals(1772339523, $update->message->date);
        $this->assertEquals("/start", $update->message->text);

        $this->assertNotNull($update->message->from);
        $this->assertEquals(325487340, $update->message->from->id);
        $this->assertFalse($update->message->from->isBot);
        $this->assertEquals("Andrew", $update->message->from->firstName);
        $this->assertEquals("Gula", $update->message->from->lastName);
        $this->assertEquals("lavulator", $update->message->from->username);
        $this->assertEquals("en", $update->message->from->languageCode);
        $this->assertTrue($update->message->from->isPremium);

        $this->assertEquals(325487340, $update->message->chat->id);
        $this->assertEquals("private", $update->message->chat->type);
        $this->assertEquals("Andrew", $update->message->chat->firstName);
        $this->assertEquals("Gula", $update->message->chat->lastName);
        $this->assertEquals("lavulator", $update->message->chat->username);

        $this->assertCount(1, $update->message->entities);
        $this->assertEquals(0, $update->message->entities[0]->offset);
        $this->assertEquals(6, $update->message->entities[0]->length);
        $this->assertEquals("bot_command", $update->message->entities[0]->type);
    }
}
