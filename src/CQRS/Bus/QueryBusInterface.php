<?php

namespace App\CQRS\Bus;

use App\CQRS\Query\QueryInterface;

interface QueryBusInterface
{
    public function ask(QueryInterface $query): mixed;
}
