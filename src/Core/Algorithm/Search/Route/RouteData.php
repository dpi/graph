<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Route;

use Dpi\Graph\Edge;
use Dpi\Graph\Node;

/**
 * The nodes and edges of found routes for RouteHydrator, built by the adapter
 * node and props factories.
 */
final readonly class RouteData
{
    /**
     * @param array<string, Node\NodeWithProps> $nodes
     *   qualified id => node
     * @param array<string, Edge\EdgeWithProps> $edges
     *   "from\0to" => edge
     */
    public function __construct(
        public array $nodes = [],
        public array $edges = [],
    ) {
    }

    public function node(string $id): Node\NodeWithProps
    {
        return $this->nodes[$id] ?? throw new \UnexpectedValueException(sprintf('No data for the node "%s"', $id));
    }

    public function edge(string $from, string $to): Edge\EdgeWithProps
    {
        return $this->edges["{$from}\0{$to}"] ?? throw new \UnexpectedValueException(sprintf('No data for the edge "%s" > "%s"', $from, $to));
    }
}
