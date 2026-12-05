<?php

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Factory;

use Dpi\Graph\Adapter;

interface GraphAdapterFactoryInterface
{
    public function create(Dsn $dsn): Adapter\GraphAdapterInterface;

    public function supports(Dsn $dsn): bool;
}
