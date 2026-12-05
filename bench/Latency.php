<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Simulated network latency for the benchmarks: a DBAL middleware that waits
 * BENCH_LATENCY_MS per round trip (every statement execution, direct query, and
 * transaction begin/commit/rollback), as if the database were that far away.
 *
 * The middleware models the wait, not bandwidth: the time to move a large
 * result over a slow link is not added. The wait spins on hrtime() rather than
 * sleeping, because usleep() overshoots by tens of microseconds.
 */
final class Latency implements Middleware
{
    public static int $roundTrips = 0;

    public function __construct(
        private readonly float $ms,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        $wait = fn () => $this->wait();

        return new class($driver, $wait) extends AbstractDriverMiddleware {
            public function __construct(
                Driver $driver,
                private readonly \Closure $wait,
            ) {
                parent::__construct($driver);
            }

            public function connect(array $params): Connection
            {
                return new LatencyConnection(parent::connect($params), $this->wait);
            }
        };
    }

    private function wait(): void
    {
        self::$roundTrips++;
        $until = hrtime(true) + (int) ($this->ms * 1e6);
        while (hrtime(true) < $until) {
        }
    }
}
