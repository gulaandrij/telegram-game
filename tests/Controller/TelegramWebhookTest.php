<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TelegramWebhookTest extends WebTestCase
{
    public function testWebhookHandleStartWithUsername(): void
    {
        $client = static::createClient();
        $container = static::getContainer();

        /** @var UserRepository $userRepository */
        $userRepository = $container->get(UserRepository::class);

        // Create a test user with a unique name for each run
        $username = 'testuser_' . uniqid();
        $user = new User($username);
        $userRepository->save($user, true);

        $payload = [
            'update_id' => 12345,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 98765, 'first_name' => 'John'],
                'chat' => ['id' => 555666, 'type' => 'private'],
                'date' => 1614552000,
                'text' => '/start ' . $username
            ]
        ];

        // The new route is /webhook/[type]
        // type: telegram (from config/packages/webhook.yaml)
        $client->request('POST', '/webhook/telegram?token=secret_token', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));

        $this->assertResponseIsSuccessful();

        $updatedUser = $userRepository->findOneByUsername($username);
        $this->assertEquals('555666', $updatedUser->telegramChatId);
    }

    public function testWebhookHandleStartNoUsername(): void
    {
        $client = static::createClient();

        $payload = [
            'update_id' => 12346,
            'message' => [
                'message_id' => 2,
                'from' => ['id' => 98765],
                'chat' => ['id' => 555666],
                'text' => '/start'
            ]
        ];

        $client->request('POST', '/webhook/telegram?token=secret_token', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));

        $this->assertResponseIsSuccessful();
    }
}
