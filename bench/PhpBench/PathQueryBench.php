<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\PhpBench;

use Dpi\Graph\Bench;

/**
 * The path queries of PathQueryOperations, timed.
 *
 * @extends GraphStoreCase<Bench\Operations\PathQueryOperations>
 */
final class PathQueryBench extends GraphStoreCase
{
    protected function operations(): Bench\Operations\PathQueryOperations
    {
        return new Bench\Operations\PathQueryOperations();
    }

    public function benchFewestHops(): void
    {
        $this->operations->fewestHops();
    }

    public function benchFewestHopsFiltered(): void
    {
        $this->operations->fewestHopsFiltered();
    }

    public function benchCheapest(): void
    {
        $this->operations->cheapest();
    }

    public function benchCheapestCapped(): void
    {
        $this->operations->cheapestCapped();
    }

    public function benchCheapestFiltered(): void
    {
        $this->operations->cheapestFiltered();
    }

    public function benchReachable(): void
    {
        $this->operations->reachable();
    }

    public function benchReachableFiltered(): void
    {
        $this->operations->reachableFiltered();
    }

    public function benchLoadPath(): void
    {
        $this->operations->loadPath();
    }
}
