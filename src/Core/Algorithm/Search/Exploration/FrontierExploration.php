<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Exploration;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;

/**
 * An exploration for adapters that read the graph one hop at a time. Each
 * deepen() reads the edges of the nodes found by the previous hop (the
 * frontier). The adapter provides three read functions, and the exploration
 * applies the scope (filter, weights and terminals), so every adapter builds
 * the graph the same way.
 *
 * Nodes that fail the filter node conditions are skipped. Terminal nodes are
 * added, but the search does not continue past terminal nodes. Edges that fail
 * the filter edge conditions, or have no weight (or cost), are skipped
 * (CompactGraph::addEdgeOf()). The rows of each hop are sorted in byte order,
 * because the order decides ties.
 *
 * A step row is [near node, far node, edge properties]. With Direction::In, the
 * near node is the edge end.
 *
 * @phpstan-type StepRow array{0: string, 1: string, 2: array<string,mixed>}
 */
final class FrontierExploration extends AbstractExploration
{
    private readonly Algorithm\Search\Graph\CompactGraph $graph;
    private int $hops = -1;

    /**
     * @var list<string>
     */
    private array $frontier = [];

    /**
     * @var array<string, true>
     */
    private array $seen;

    /**
     * Milliseconds spent in adapter reads.
     */
    private float $ms = 0.0;

    /**
     * @param positive-int $maxHops
     * @param \Closure(string, Algorithm\Search\SearchScope): (array<string,mixed>|null) $start
     *   the start node properties (at least the scope nodeFields()), or null
     *   when the node does not exist
     * @param \Closure(list<string>, Algorithm\Search\SearchScope): list<StepRow> $step
     *   the edges to follow from the nodes
     * @param \Closure(list<string>, Algorithm\Search\SearchScope): array<string, array<string,mixed>> $props
     *   the properties (at least the scope nodeFields()) of the nodes found by
     *   $step; called only when the scope needsNodeProps()
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): Algorithm\Search\Route\RouteData $routeData
     * @param (\Closure(Algorithm\Search\Graph\CompactGraph, float): void)|null $loaded
     *   called after each read with the graph and the total read time in
     *   milliseconds, for adapters that report search cost
     *   (LoadReporterInterface)
     */
    public function __construct(
        private readonly string $from,
        private readonly int $maxHops,
        private readonly Algorithm\Search\SearchScope $scope,
        private readonly \Closure $start,
        private readonly \Closure $step,
        private readonly \Closure $props,
        \Closure $routeData,
        private readonly ?\Closure $loaded = null,
    ) {
        parent::__construct($routeData);
        $this->graph = new Algorithm\Search\Graph\CompactGraph();
        $this->seen = [$from => true];
    }

    public function graph(): Algorithm\Search\Graph\CompactGraph
    {
        return $this->graph;
    }

    public function hops(): int
    {
        return max(0, $this->hops);
    }

    public function deepen(): bool
    {
        if (-1 === $this->hops) {
            $this->hops = 0;

            return $this->timed($this->addStart(...));
        }
        if ($this->hops >= $this->maxHops || [] === $this->frontier) {
            return false;
        }
        $this->timed($this->step(...));
        $this->hops++;

        return true;
    }

    public function reachAll(): void
    {
        while ($this->deepen()) {
        }
    }

    /**
     * Runs a read, and reports the read cost to $loaded.
     *
     * @template R
     *
     * @param \Closure(): R $read
     *
     * @return R
     */
    private function timed(\Closure $read): mixed
    {
        $start = hrtime(true);
        $result = $read();
        $this->ms += (hrtime(true) - $start) / 1e6;
        if (null !== $this->loaded) {
            ($this->loaded)($this->graph, $this->ms);
        }

        return $result;
    }

    /**
     * Adds the start node when the start node exists, and either passes the
     * filter node conditions, or the filter exempts the start. The start node
     * is never a terminal.
     */
    private function addStart(): bool
    {
        $props = ($this->start)($this->from, $this->scope);
        if (null === $props) {
            return false;
        }
        $matches = $this->scope->filter->nodeMatches([...$props, ...Adapter\Storage\StorageIds::idProps($this->from)]);
        if (!$matches && !$this->scope->filter->exemptStart) {
            return false;
        }
        $this->graph->addNode($this->from, startOnly: !$matches);
        $this->frontier = [$this->from];

        return true;
    }

    private function step(): void
    {
        $rows = ($this->step)($this->frontier, $this->scope);
        usort($rows, static fn (array $x, array $y): int => 0 !== ($byNear = strcmp($x[0], $y[0])) ? $byNear : strcmp($x[1], $y[1]));

        $new = [];
        foreach ($rows as [, $far]) {
            if (!isset($this->seen[$far])) {
                $this->seen[$far] = true;
                $new[] = $far;
            }
        }
        sort($new, \SORT_STRING);

        $props = $this->scope->needsNodeProps() && [] !== $new ? ($this->props)($new, $this->scope) : null;
        $this->frontier = [];
        foreach ($new as $id) {
            $terminal = false;
            if (null !== $props) {
                if (!isset($props[$id])) {
                    continue;
                }
                $nodeProps = [...$props[$id], ...Adapter\Storage\StorageIds::idProps($id)];
                if (!$this->scope->filter->nodeMatches($nodeProps)) {
                    continue;
                }
                $terminal = $this->scope->terminals->matches($nodeProps);
            }
            $this->graph->addNode($id, terminal: $terminal);
            if (!$terminal) {
                $this->frontier[] = $id;
            }
        }

        foreach ($rows as [$near, $far, $edgeProps]) {
            // Skipped when either node is missing.
            $this->graph->addEdgeOf($near, $far, $edgeProps, $this->scope->weightProp, $this->scope->costProp, $this->scope->filter);
        }
    }
}
