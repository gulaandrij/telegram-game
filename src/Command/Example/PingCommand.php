<?php

namespace App\Command\Example;

use App\CQRS\Command\CommandInterface;

final readonly class PingCommand implements CommandInterface
{
    public function __construct(public string $message = 'ping')
    {
    }
}
