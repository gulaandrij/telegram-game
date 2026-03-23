<?php

namespace App\Controller\Example;

use App\CQRS\Bus\CommandBusInterface;
use App\CQRS\Bus\QueryBusInterface;
use App\Command\Example\AsyncPingCommand;
use App\Command\Example\PingCommand;
use App\Query\Example\GetStatusQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

final class ExampleController extends AbstractController
{
    public function __construct(
        private readonly CommandBusInterface $commandBus,
        private readonly QueryBusInterface $queryBus
    ) {
    }

    #[\Symfony\Component\Routing\Attribute\Route('/example/ping', name: 'app_example_ping', methods: ['GET'])]
    public function ping(): JsonResponse
    {
        $command = new PingCommand('Example message from Controller');
        $this->commandBus->dispatch($command);

        return new JsonResponse(['message' => 'Command dispatched! Check your error logs for confirmation.']);
    }

    #[\Symfony\Component\Routing\Attribute\Route('/example/async-ping', name: 'app_example_async_ping', methods: ['GET'])]
    public function asyncPing(): JsonResponse
    {
        $command = new AsyncPingCommand('Example async message from Controller');
        $this->commandBus->dispatch($command);

        return new JsonResponse(['message' => 'Async command dispatched! It will be processed by the worker.']);
    }

    #[\Symfony\Component\Routing\Attribute\Route('/example/status', name: 'app_example_status', methods: ['GET'])]
    public function status(): JsonResponse
    {
        $query = new GetStatusQuery();
        /** @var string $result */
        $result = $this->queryBus->ask($query);

        return new JsonResponse(['status' => $result]);
    }
}
