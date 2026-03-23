<?php

namespace App\Query\Example;

use App\CQRS\Query\QueryHandlerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final class GetStatusHandler implements QueryHandlerInterface
{
    public function __invoke(GetStatusQuery $query): string
    {
        // For demonstration, return a simple string response.
        return 'System Status: UP';
    }
}
