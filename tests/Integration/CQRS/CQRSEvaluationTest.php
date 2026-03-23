<?php

namespace App\Tests\Integration\CQRS;

use App\Command\Example\AsyncPingCommand;
use App\Command\Example\PingCommand;
use App\Query\Example\GetStatusQuery;
use App\CQRS\Bus\CommandBusInterface;
use App\CQRS\Bus\QueryBusInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Test\LowLevelTestDescriptor;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class CQRSEvaluationTest extends KernelTestCase
{
    public function testExamplePingCommandIsHandled(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        /** @var CommandBusInterface $commandBus */
        $commandBus = $container->get(CommandBusInterface::class);

        $command = new PingCommand('Integration test message');

        // This should not throw any exceptions
        $commandBus->dispatch($command);
    }

    public function testExampleGetStatusQueryIsHandled(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        /** @var QueryBusInterface $queryBus */
        $queryBus = $container->get(QueryBusInterface::class);

        $query = new GetStatusQuery();
        $result = $queryBus->ask($query);

        $this->assertEquals('System Status: UP', $result);
    }

    public function testExampleAsyncPingCommandIsDispatched(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        /** @var CommandBusInterface $commandBus */
        $commandBus = $container->get(CommandBusInterface::class);

        $command = new AsyncPingCommand('Integration async test message');

        // This should dispatch the message to the 'async' transport
        $commandBus->dispatch($command);
    }
}
