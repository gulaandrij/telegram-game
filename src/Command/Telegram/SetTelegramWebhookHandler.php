<?php

namespace App\Command\Telegram;

use App\CQRS\Command\CommandHandlerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class SetTelegramWebhookHandler implements CommandHandlerInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $telegramBotToken,
    ) {
    }

    public function __invoke(SetTelegramWebhookCommand $command): void
    {
        $url = sprintf('https://api.telegram.org/bot%s/setWebhook?url=%s', $this->telegramBotToken, urlencode($command->webhookUrl));

        $response = $this->httpClient->request('POST', $url);

        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException(sprintf('Failed to set Telegram webhook: %s', $response->getContent(false)));
        }
    }
}
