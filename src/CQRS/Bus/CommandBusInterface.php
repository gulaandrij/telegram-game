<?php

namespace App\CQRS\Bus;

use App\CQRS\Command\CommandInterface;

interface CommandBusInterface
{
    public function dispatch(CommandInterface $command): void;
}
