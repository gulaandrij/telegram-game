<?php

namespace App\Tests\Integration\Webhook;

use App\Webhook\TelegramRequestParser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

class TelegramRequestParserTest extends TestCase
{
    private TelegramRequestParser $parser;
    private string $secret = '8294213049:AAHdv5ZrQ-0g81rrekAnLuiI4nE93pMGx1I';

    protected function setUp(): void
    {
        $this->parser = new TelegramRequestParser();
    }

    public function testParseValidPayload(): void
    {
        $json = '{
            "update_id": 538124700,
            "message": {
                "message_id": 1,
                "from": {
                    "id": 325487340,
                    "is_bot": false,
                    "first_name": "Andrew",
                    "last_name": "Gula",
                    "username": "lavulator",
                    "language_code": "en",
                    "is_premium": true
                },
                "chat": {
                    "id": 325487340,
                    "first_name": "Andrew",
                    "last_name": "Gula",
                    "username": "lavulator",
                    "type": "private"
                },
                "date": 1772339523,
                "text": "/start",
                "entities": [
                    {
                        "offset": 0,
                        "length": 6,
                        "type": "bot_command"
                    }
                ]
            }
        }';

        $request = Request::create(
            '/webhook/telegram?token=' . $this->secret,
            'POST',
            [],
            [],
            [],
            [],
            $json
        );

        $event = $this->parser->parse($request, $this->secret);

        $this->assertInstanceOf(RemoteEvent::class, $event);
        $this->assertEquals('telegram.update', $event->getName());
        $this->assertEquals('538124700', $event->getId());
        $this->assertEquals(json_decode($json, true), $event->getPayload());
    }

    public function testParseInvalidSecret(): void
    {
        $request = Request::create(
            '/webhook/telegram?token=wrong_secret',
            'POST',
            [],
            [],
            [],
            [],
            '{"update_id": 123}'
        );

        $this->expectException(RejectWebhookException::class);
        // Not checking code as RejectWebhookException uses it for HTTP status code, not exception code

        $this->parser->parse($request, $this->secret);
    }
}
