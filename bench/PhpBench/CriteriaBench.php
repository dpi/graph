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
 * The reads with criteria of CriteriaOperations, timed.
 *
 * @extends GraphStoreCase<Bench\Operations\CriteriaOperations>
 */
final class CriteriaBench extends GraphStoreCase
{
    protected function operations(): Bench\Operations\CriteriaOperations
    {
        return new Bench\Operations\CriteriaOperations();
    }

    public function benchNodesVerbatim(): int
    {
        return $this->operations->nodesVerbatim();
    }

    public function benchNodesText(): int
    {
        return $this->operations->nodesText();
    }

    public function benchEdgesVerbatim(): int
    {
        return $this->operations->edgesVerbatim();
    }

    public function benchEdgesNarrow(): int
    {
        return $this->operations->edgesNarrow();
    }

    public function benchNodesByIds(): int
    {
        return $this->operations->nodesByIds();
    }

    public function benchEdgesOfMany(): int
    {
        return $this->operations->edgesOfMany();
    }

    public function benchEdgesFromNarrow(): int
    {
        return $this->operations->edgesFromNarrow();
    }

    public function benchNodesPage(): int
    {
        return $this->operations->nodesPage();
    }
}
