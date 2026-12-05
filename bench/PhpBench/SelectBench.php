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
 * The reads without criteria of SelectOperations, the baseline of
 * CriteriaBench, timed.
 *
 * @extends GraphStoreCase<Bench\Operations\SelectOperations>
 */
final class SelectBench extends GraphStoreCase
{
    protected function operations(): Bench\Operations\SelectOperations
    {
        return new Bench\Operations\SelectOperations();
    }

    public function benchNodes(): int
    {
        return $this->operations->nodes();
    }

    public function benchEdges(): int
    {
        return $this->operations->edges();
    }

    public function benchScanNodesVerbatim(): int
    {
        return $this->operations->scanNodesVerbatim();
    }

    public function benchScanNodesText(): int
    {
        return $this->operations->scanNodesText();
    }

    public function benchScanEdgesVerbatim(): int
    {
        return $this->operations->scanEdgesVerbatim();
    }

    public function benchScanEdgesNarrow(): int
    {
        return $this->operations->scanEdgesNarrow();
    }

    public function benchLoadNodesOneByOne(): int
    {
        return $this->operations->loadNodesOneByOne();
    }

    public function benchEdgesOfOneByOne(): int
    {
        return $this->operations->edgesOfOneByOne();
    }
}
