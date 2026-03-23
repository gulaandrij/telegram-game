<?php

namespace App\Tests\Integration\RemoteEvent;

use App\Entity\User;
use App\RemoteEvent\TelegramRemoteEventConsumer;
use App\Repository\UserRepository;
use App\Service\TelegramNotifier;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RemoteEvent\RemoteEvent;

class TelegramRemoteEventConsumerTest extends TestCase
{
    private UserRepository $userRepository;
    private TelegramNotifier $telegramNotifier;
    private TelegramRemoteEventConsumer $consumer;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->telegramNotifier = $this->createMock(TelegramNotifier::class);
        $this->consumer = new TelegramRemoteEventConsumer(
            $this->userRepository,
            $this->telegramNotifier
        );
    }

    public function testConsumeWithStartCommand(): void
    {
        $payload = [
            'update_id' => 538124700,
            'message' => [
                'message_id' => 1,
                'from' => [
                    'id' => 325487340,
                    'is_bot' => false,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'username' => 'lavulator',
                    'language_code' => 'en',
                    'is_premium' => true
                ],
                'chat' => [
                    'id' => 325487340,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'username' => 'lavulator',
                    'type' => 'private'
                ],
                'date' => 1772339523,
                'text' => '/start lavulator',
                'entities' => [
                    [
                        'offset' => 0,
                        'length' => 6,
                        'type' => 'bot_command'
                    ]
                ]
            ]
        ];

        $event = new RemoteEvent('telegram.update', '538124700', $payload);

        $user = new User('lavulator');
        $this->userRepository->expects($this->once())
            ->method('findOneByUsername')
            ->with('lavulator')
            ->willReturn($user);

        $this->userRepository->expects($this->once())
            ->method('save')
            ->with($user, true);

        $this->telegramNotifier->expects($this->once())
            ->method('notify')
            ->with($user, $this->stringContains('successfully linked'));

        $this->consumer->consume($event);

        $this->assertEquals('325487340', $user->telegramChatId);
    }

    public function testConsumeWithStartFromExamplePayloadWithNewUser(): void
    {
        $payload = [
            'update_id' => 538124700,
            'message' => [
                'message_id' => 1,
                'from' => [
                    'id' => 325487340,
                    'is_bot' => false,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'username' => 'new_user',
                    'language_code' => 'en',
                    'is_premium' => true
                ],
                'chat' => [
                    'id' => 325487340,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'username' => 'new_user',
                    'type' => 'private'
                ],
                'date' => 1772339523,
                'text' => '/start',
                'entities' => [
                    [
                        'offset' => 0,
                        'length' => 6,
                        'type' => 'bot_command'
                    ]
                ]
            ]
        ];

        $event = new RemoteEvent('telegram.update', '538124700', $payload);

        $this->userRepository->expects($this->once())
            ->method('findOneByUsername')
            ->with('new_user')
            ->willReturn(null);

        $this->userRepository->expects($this->once())
            ->method('save')
            ->with($this->callback(function (User $user) {
                return $user->username === 'new_user' && $user->telegramChatId === '325487340';
            }), true);

        $this->telegramNotifier->expects($this->once())
            ->method('notify')
            ->with($this->isInstanceOf(User::class), $this->stringContains('account has been created'));

        $this->consumer->consume($event);
    }

    public function testConsumeWithStartFromExamplePayloadWithoutUsername(): void
    {
        $payload = [
            'update_id' => 538124700,
            'message' => [
                'message_id' => 1,
                'from' => [
                    'id' => 325487340,
                    'is_bot' => false,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'username' => null,
                    'language_code' => 'en',
                    'is_premium' => true
                ],
                'chat' => [
                    'id' => 325487340,
                    'first_name' => 'Andrew',
                    'last_name' => 'Gula',
                    'type' => 'private'
                ],
                'date' => 1772339523,
                'text' => '/start',
                'entities' => [
                    [
                        'offset' => 0,
                        'length' => 6,
                        'type' => 'bot_command'
                    ]
                ]
            ]
        ];

        $event = new RemoteEvent('telegram.update', '538124700', $payload);

        // When /start is sent without a username, the consumer should notify with instructions
        $this->telegramNotifier->expects($this->once())
            ->method('notify')
            ->with('325487340', $this->stringContains('use: `/start [username]`'));

        $this->consumer->consume($event);
    }
}
