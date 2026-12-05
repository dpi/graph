<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Operations;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;

final class CriteriaOperations extends StoreOperations
{
    public function nodesVerbatim(): int
    {
        return $this->count($this->graph->nodes(new Filter\Criteria\NodeCriteria(['closed' => true])));
    }

    public function nodesText(): int
    {
        return $this->count($this->graph->nodes(new Filter\Criteria\NodeCriteria(text: [Filter\TextMatch::startsWith('name', 'Node 99')])));
    }

    public function edgesVerbatim(): int
    {
        return $this->count($this->graph->edges(new Filter\Criteria\EdgeCriteria(['toll' => true])));
    }

    public function edgesNarrow(): int
    {
        return $this->count($this->graph->edges(new Filter\Criteria\EdgeCriteria(['toll' => true], conditions: [Filter\Condition::lt('minutes', 5)])));
    }

    public function nodesByIds(): int
    {
        return $this->count($this->graph->nodes(new Filter\Criteria\NodeCriteria(ids: $this->ids())));
    }

    public function edgesOfMany(): int
    {
        return count($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: $this->ids(),
        )));
    }

    public function edgesFromNarrow(): int
    {
        return $this->count($this->graph->edges(new Filter\Criteria\EdgeCriteria(from: $this->ids(), conditions: [Filter\Condition::lt('minutes', 20)])));
    }

    public function nodesPage(): int
    {
        return $this->count($this->graph->nodes(new Filter\Criteria\NodeCriteria(limit: 50, offset: 5000)));
    }

    /**
     * @param iterable<mixed> $read
     */
    private function count(iterable $read): int
    {
        $count = 0;
        foreach ($read as $_) {
            ++$count;
        }

        return $count;
    }
}
