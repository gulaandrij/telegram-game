<?php

namespace App\Command\Example;

use App\CQRS\Command\CommandInterface;

final readonly class AsyncPingCommand implements CommandInterface
{
    public function __construct(public string $message = 'async ping')
    {
    }
}
