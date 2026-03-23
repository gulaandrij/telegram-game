<?php

namespace App\RemoteEvent;

use App\Dto\Telegram\TelegramUpdate;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\TelegramGameService;
use App\Service\TelegramNotifier;
use Symfony\Component\RemoteEvent\Attribute\AsRemoteEventConsumer;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;

#[AsRemoteEventConsumer(name: 'telegram')]
final readonly class TelegramRemoteEventConsumer implements ConsumerInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private TelegramNotifier $telegramNotifier,
        private TelegramGameService $telegramGameService
    ) {
    }

    public function consume(RemoteEvent $event): void
    {
        if ($event->getName() !== 'telegram.update') {
            return;
        }

        $payload = $event->getPayload();
        $update = TelegramUpdate::fromArray($payload);

        if (!$update->message) {
            return;
        }

        $chatId = (string)$update->message->chat->id;
        $text = $update->message->text ?? '';
        $telegramUsername = $update->message->from?->username;

        $user = null;
        if ($telegramUsername) {
            $user = $this->userRepository->findOneByUsername($telegramUsername);
        }

        if (str_starts_with($text, '/start') || str_starts_with($text, '/newgame')) {
            $parts = explode(' ', $text);

            if (count($parts) > 1) {
                // Link account by provided username
                $requestedUsername = $parts[1];
                $user = $this->userRepository->findOneByUsername($requestedUsername);
                if ($user instanceof User) {
                    $user->telegramChatId = $chatId;
                    $this->userRepository->save($user, true);
                    $this->telegramNotifier->notify($user, "Your account has been successfully linked!");
                } else {
                    $this->telegramNotifier->notify($chatId, "User $requestedUsername not found.");
                }
                return;
            }

            if ($user instanceof User) {
                $user->telegramChatId = $chatId;
                $this->userRepository->save($user, true);
                $this->telegramNotifier->notify($user, "Welcome back, $user->username!");
                $this->telegramGameService->handleInput($chatId, $user->username, '');
            } else {
                if ($telegramUsername) {
                    $user = new User($telegramUsername);
                    $user->telegramChatId = $chatId;
                    $this->userRepository->save($user, true);
                    $this->telegramNotifier->notify($user, "Welcome! Your account has been created.");
                    $this->telegramGameService->handleInput($chatId, $user->username, '');
                } else {
                    $this->telegramNotifier->notify($chatId, "Welcome! To link your game account, use: <code>/start [username]</code> or ensure you have a Telegram username.");
                }
            }
            return;
        }

        if ($user instanceof User) {
            $this->telegramGameService->handleInput($chatId, $user->username, $text);
        } else {
            $this->telegramNotifier->notify($chatId, "Please type /start to begin.");
        }
    }
}
