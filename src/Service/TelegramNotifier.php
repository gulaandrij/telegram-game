<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\Notifier\Bridge\Telegram\Reply\Markup\ReplyKeyboardMarkup;
use Symfony\Component\Notifier\Bridge\Telegram\Reply\Markup\Button\KeyboardButton;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;

class TelegramNotifier
{
    public function __construct(
        private readonly ChatterInterface $chatter
    ) {
    }

    public function notify(User|string $userOrChatId, string $message, ?array $keyboard = null): void
    {
        $chatId = $userOrChatId instanceof User ? $userOrChatId->telegramChatId : $userOrChatId;

        if (!$chatId) {
            return;
        }
        $telegramOptions = (new TelegramOptions())
            ->chatId("$chatId")
            ->parseMode(TelegramOptions::PARSE_MODE_HTML)
            ->disableWebPagePreview(false)
            ->disableNotification(false)
        ;

        if ($keyboard) {
            $replyMarkup = new ReplyKeyboardMarkup();
            $replyMarkup->resizeKeyboard(true);
            foreach ($keyboard as $row) {
                $buttons = [];
                foreach ($row as $label) {
                    $buttons[] = new KeyboardButton($label);
                }
                $replyMarkup->keyboard($buttons);
            }
            $telegramOptions->replyMarkup($replyMarkup);
        }

        $chatMessage = new ChatMessage($message);
        $chatMessage->options($telegramOptions);

        try {
            $this->chatter->send($chatMessage);
        } catch (\Exception) {
        }
    }
}
