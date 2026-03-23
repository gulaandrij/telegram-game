<?php

namespace App\Tests\Integration\Command\Telegram;

use App\Command\Telegram\SetTelegramWebhookCommand;
use App\Command\Telegram\SetTelegramWebhookHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class SetTelegramWebhookHandlerTest extends TestCase
{
    public function testInvokeSetsWebhookSuccessfully(): void
    {
        $webhookUrl = 'https://example.com/webhook?token=secret';
        $botToken = '123456789:ABCDEF';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $response = $this->createMock(ResponseInterface::class);

        $response->method('getStatusCode')->willReturn(200);

        $httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                sprintf('https://api.telegram.org/bot%s/setWebhook?url=%s', $botToken, urlencode($webhookUrl))
            )
            ->willReturn($response);

        $handler = new SetTelegramWebhookHandler($httpClient, $botToken);
        $command = new SetTelegramWebhookCommand($webhookUrl);

        $handler($command);
    }

    public function testInvokeThrowsExceptionOnFailure(): void
    {
        $webhookUrl = 'https://example.com/webhook';
        $botToken = '123456789:ABCDEF';

        $httpClient = $this->createMock(HttpClientInterface::class);
        $response = $this->createMock(ResponseInterface::class);

        $response->method('getStatusCode')->willReturn(400);
        $response->method('getContent')->willReturn('Error message');

        $httpClient->method('request')->willReturn($response);

        $handler = new SetTelegramWebhookHandler($httpClient, $botToken);
        $command = new SetTelegramWebhookCommand($webhookUrl);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to set Telegram webhook: Error message');

        $handler($command);
    }
}
