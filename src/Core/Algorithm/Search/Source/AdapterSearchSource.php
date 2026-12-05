<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Source;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Dpi\Graph\Traversal;

/**
 * The search source for an adapter without a search source. Reads the whole
 * graph with nodes() and edges(), then reads the found nodes and edges by id.
 * Works on any adapter, but is slow on a large graph.
 */
final readonly class AdapterSearchSource implements SearchSourceInterface
{
    private Adapter\Storage\StorageIds $ids;

    public function __construct(
        private Adapter\GraphAdapterInterface $adapter,
    ) {
        $this->ids = new Adapter\Storage\StorageIds($adapter->idProperty());
    }

    /**
     * @param positive-int $maxHops
     */
    public function explore(string $from, int $maxHops, Algorithm\Search\SearchScope $scope): Algorithm\Search\Exploration\ExplorationInterface
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();
        foreach ($this->adapter->nodes() as $node => $props) {
            $id = $this->ids->qualified($node->id());
            $nodeProps = [...$props->toArray(), ...Adapter\Storage\StorageIds::idProps($id)];
            $matches = $scope->filter->nodeMatches($nodeProps);
            // The graph is shared by all start nodes. With an exempt start, any
            // node can be the start.
            if ($matches || $scope->filter->exemptStart) {
                $graph->addNode($id, startOnly: !$matches, terminal: $scope->terminals->matches($nodeProps));
            }
        }

        $edges = [];
        foreach ($this->adapter->edges() as $edge => $props) {
            [$near, $far] = [$this->ids->qualified($edge->from->id()), $this->ids->qualified($edge->to->id())];
            $edges[] = Traversal\Direction::In === $scope->direction ? [$far, $near, $props->toArray()] : [$near, $far, $props->toArray()];
        }
        // Sort, because the order decides ties.
        usort($edges, static fn (array $x, array $y): int => 0 !== ($byNear = strcmp($x[0], $y[0])) ? $byNear : strcmp($x[1], $y[1]));
        foreach ($edges as [$near, $far, $props]) {
            $graph->addEdgeOf($near, $far, $props, $scope->weightProp, $scope->costProp, $scope->filter);
        }

        return new Algorithm\Search\Exploration\WholeGraphExploration($maxHops, $graph, $this->routeData(...));
    }

    /**
     * @param list<string> $ids
     * @param list<array{0: string, 1: string}> $edges
     */
    private function routeData(array $ids, array $edges): Algorithm\Search\Route\RouteData
    {
        $nodes = [];
        foreach ($this->adapter->nodes(new Filter\Criteria\NodeCriteria(ids: array_map($this->ids->id(...), $ids))) as $node => $props) {
            $nodes[$this->ids->qualified($node->id())] = new Node\NodeWithProps($node, $props);
        }
        $found = [];
        if ([] !== $edges) {
            $criteria = new Filter\Criteria\EdgeCriteria(ids: array_map(fn (array $e) => $this->ids->edge($e[0], $e[1]), $edges));
            foreach ($this->adapter->edges($criteria) as $edge => $props) {
                $found[$this->ids->qualified($edge->from->id()) . "\0" . $this->ids->qualified($edge->to->id())] = new Edge\EdgeWithProps($edge, $props);
            }
        }

        return new Algorithm\Search\Route\RouteData($nodes, $found);
    }
}
