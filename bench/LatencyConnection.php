<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

/**
 * A connection that waits the Latency time before each round trip.
 */
final class LatencyConnection extends AbstractConnectionMiddleware
{
    public function __construct(
        Connection $connection,
        private readonly \Closure $wait,
    ) {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        $wait = $this->wait;

        return new class(parent::prepare($sql), $wait) extends AbstractStatementMiddleware {
            public function __construct(
                Statement $statement,
                private readonly \Closure $wait,
            ) {
                parent::__construct($statement);
            }

            public function execute(): Result
            {
                ($this->wait)();

                return parent::execute();
            }
        };
    }

    public function query(string $sql): Result
    {
        ($this->wait)();

        return parent::query($sql);
    }

    public function exec(string $sql): int|string
    {
        ($this->wait)();

        return parent::exec($sql);
    }

    public function beginTransaction(): void
    {
        ($this->wait)();
        parent::beginTransaction();
    }

    public function commit(): void
    {
        ($this->wait)();
        parent::commit();
    }

    public function rollBack(): void
    {
        ($this->wait)();
        parent::rollBack();
    }
}
