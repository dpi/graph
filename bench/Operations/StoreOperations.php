<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Operations;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Source;

abstract class StoreOperations
{
    /**
     * Source/target pairs.
     */
    public const PAIRS = 8;

    /**
     * Length of the random walk that chooses each target.
     */
    public const HOPS = 6;

    /**
     * maxHops passed to cheapestPaths.
     */
    protected const MAX_HOPS = 8;

    /**
     * Nodes per selection of ids (ids()).
     */
    protected const IDS = 50;

    final protected GraphStoreInterface $graph;

    /**
     * Nodes in the graph.
     */
    final protected int $size;

    /**
     * @var list<Source\Endpoints>
     */
    private array $pairs = [];

    private int $next = 0;

    /**
     * Runs the operations on $graph, which contains the Stores::ensureGraph()
     * graph of $nodes nodes.
     */
    public function open(GraphStoreInterface $graph, int $nodes): void
    {
        $this->graph = $graph;
        $this->size = $nodes;
        $this->pairs = (new Source\Bench\GraphGenerator($nodes))->pairs(self::PAIRS, self::HOPS);
    }

    /**
     * IDS nodes spread over the graph, whatever the graph size (at least 1000
     * nodes).
     *
     * @return list<Id\NodeId>
     */
    final protected function ids(): array
    {
        return array_map(fn (int $i): Id\NodeId => Id\NodeId::of('N' . ($i * 197 % $this->size)), range(0, self::IDS - 1));
    }

    /**
     * The next source/target pair, round and round.
     */
    final protected function pair(): Source\Endpoints
    {
        return $this->pairs[$this->next++ % count($this->pairs)];
    }
}
