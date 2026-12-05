<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Graph;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;

/**
 * A small graph format for the path algorithms. Nodes are integers, and edges
 * are parallel arrays of ints and floats. Without property maps, an edge uses
 * about 40 bytes instead of about 1.4 KB.
 *
 * Filters run while the graph loads, so a node or edge that fails the filters
 * is never added. The full node and edge data is read later, only for the
 * returned paths.
 *
 * A CompactGraph can be serialized, to cache the graph between requests.
 */
final class CompactGraph
{
    /**
     * @var list<string>
     *   index => node id
     */
    private array $ids = [];

    /**
     * @var array<string, int<0, max>>
     *   node id => index
     */
    private array $index = [];

    /**
     * @var list<int<0, max>>
     *   edge => index of the target node
     */
    private array $to = [];

    /**
     * @var array<int, float>
     *   edge => weight; only edges added with a weight
     */
    private array $weight = [];

    /**
     * @var array<int, float>
     *   edge => cost; only edges added with a cost
     */
    private array $cost = [];

    /**
     * @var array<int, list<int>>
     *   node index => the outgoing edges
     */
    private array $out = [];

    /**
     * @var array<int, true>
     *   nodes where a path can start, but never enter (see addNode())
     */
    private array $startOnly = [];

    /**
     * @var array<int, true>
     *   nodes that reachable() can enter but never leave, unless the search
     *   starts at the node
     */
    private array $terminal = [];

    /**
     * Adds a node. The caller skips nodes that fail the filter node conditions,
     * unless the filter exempts the start node. Then the caller adds the node
     * with $startOnly: a search can start at the node, but never enters the
     * node. reachable() stops at a $terminal node (see Reachable).
     */
    public function addNode(string $id, bool $startOnly = false, bool $terminal = false): void
    {
        if ($startOnly) {
            $this->startOnly[count($this->ids)] = true;
        }
        if ($terminal) {
            $this->terminal[count($this->ids)] = true;
        }
        $this->index[$id] = count($this->ids);
        $this->ids[] = $id;
    }

    /**
     * Adds an edge. Does nothing when either node is missing (filtered out, or
     * does not exist).
     */
    public function addEdge(string $from, string $to, ?float $weight = null, ?float $cost = null): void
    {
        if (!isset($this->index[$from], $this->index[$to])) {
            return;
        }

        $edge = count($this->to);
        $this->to[] = $this->index[$to];
        if (null !== $weight) {
            $this->weight[$edge] = $weight;
        }
        if (null !== $cost) {
            $this->cost[$edge] = $cost;
        }
        $this->out[$this->index[$from]][] = $edge;
    }

    /**
     * Calls addEdge() for an edge with $props. Skips the edge when the edge
     * fails the filter edge conditions, or has no weight (or cost) for the
     * search, because a search cannot use the edge. Returns false when the edge
     * is skipped.
     *
     * @param array<string,mixed> $props
     */
    public function addEdgeOf(string $from, string $to, array $props, ?string $weightProp, ?string $costProp, Filter\PathFilter $filter): bool
    {
        if (!$filter->edgeMatches($props)) {
            return false;
        }
        $weight = null === $weightProp ? null : self::nonNegative($props[$weightProp] ?? null);
        $cost = null === $costProp ? null : self::nonNegative($props[$costProp] ?? null);
        if ((null !== $weightProp && null === $weight) || (null !== $costProp && null === $cost)) {
            // A search cannot use an edge without the weight (or cost).
            return false;
        }
        $this->addEdge($from, $to, $weight, $cost);

        return true;
    }

    /**
     * @return int<0, max>
     */
    public function nodeCount(): int
    {
        return count($this->ids);
    }

    /**
     * @return int<0, max>
     */
    public function edgeCount(): int
    {
        return count($this->to);
    }

    /**
     * Breadth-first search. The first path found to $to has the fewest hops.
     *
     * @param int<0, max> $maxHops
     */
    public function fewestHops(string $from, string $to, int $maxHops): ?Algorithm\Search\Route\Route
    {
        if (!isset($this->index[$from], $this->index[$to])) {
            return null;
        }
        [$start, $goal] = [$this->index[$from], $this->index[$to]];
        if (isset($this->startOnly[$goal])) {
            return null;
        }
        if ($start === $goal) {
            return new Algorithm\Search\Route\Route([$from]);
        }

        /** @var array<int, int<-1, max>> $via node => previous node */
        $via = [$start => -1];
        $queue = [$start];
        $depth = [$start => 0];

        for ($i = 0; $i < count($queue); $i++) {
            $current = $queue[$i];
            if ($depth[$current] >= $maxHops) {
                continue;
            }

            foreach ($this->out[$current] ?? [] as $edge) {
                $next = $this->to[$edge];
                if (isset($via[$next]) || isset($this->startOnly[$next])) {
                    continue;
                }
                $via[$next] = $current;
                $depth[$next] = $depth[$current] + 1;
                if ($next === $goal) {
                    $ids = [];
                    for ($at = $goal; -1 !== $at; $at = $via[$at]) {
                        $ids[] = $this->ids[$at];
                    }

                    return new Algorithm\Search\Route\Route(array_reverse($ids));
                }
                $queue[] = $next;
            }
        }

        return null;
    }

    /**
     * Finds the $limit cheapest simple paths with a uniform-cost search: always
     * extends the cheapest partial path first. The search stops after $limit
     * complete paths. Every edge has a weight (and a cost, with a cost cap),
     * because edges without those values were skipped during loading.
     *
     * @param positive-int $limit
     * @param int<0, max> $maxHops
     *
     * @return list<Algorithm\Search\Route\Route>
     */
    public function cheapestPaths(string $from, string $to, int $limit, int $maxHops, bool $withCost, int|float|null $maxCost): array
    {
        if (!isset($this->index[$from], $this->index[$to]) || $from === $to || isset($this->startOnly[$this->index[$to]])) {
            return [];
        }
        [$start, $goal] = [$this->index[$from], $this->index[$to]];

        $heap = new PartialPathHeap();
        $seq = 0;
        $heap->insert(new PartialPath(0.0, $seq++, 0.0, $start, [$start], [$start => true]));

        $found = [];
        while (!$heap->isEmpty() && count($found) < $limit) {
            $partial = $heap->extract();

            if ($partial->at === $goal) {
                $found[] = new Algorithm\Search\Route\Route(
                    array_map(fn (int $i): string => $this->ids[$i], $partial->nodes),
                    $partial->weight,
                    $withCost ? $partial->cost : null,
                );
                continue;
            }
            // A path of n nodes has n - 1 hops.
            if (count($partial->nodes) > $maxHops) {
                continue;
            }

            foreach ($this->out[$partial->at] ?? [] as $edge) {
                $next = $this->to[$edge];
                if (isset($partial->visited[$next]) || isset($this->startOnly[$next])) {
                    continue;
                }

                $cost = $partial->cost;
                if ($withCost) {
                    $cost += $this->cost[$edge];
                    if (null !== $maxCost && $cost > $maxCost) {
                        continue;
                    }
                }

                $heap->insert(new PartialPath(
                    $partial->weight + $this->weight[$edge],
                    $seq++,
                    $cost,
                    $next,
                    [...$partial->nodes, $next],
                    $partial->visited + [$next => true],
                ));
            }
        }

        return $found;
    }

    /**
     * Breadth-first search that never leaves a terminal node, except the start
     * node. The `via` of each reached node is the previous node: of the nodes
     * one hop closer, the node with the lowest id.
     *
     * @param int<0, max> $maxHops
     *
     * @return list<array{id: string, hops: int, via: string}>
     *   sorted by hops, then id; without $from
     */
    public function reachable(string $from, int $maxHops): array
    {
        if (!isset($this->index[$from])) {
            return [];
        }

        $start = $this->index[$from];
        $depth = [$start => 0];
        /** @var array<int, int> $via */
        $via = [];
        $queue = [$start];
        for ($i = 0; $i < count($queue); $i++) {
            $current = $queue[$i];
            if ($depth[$current] >= $maxHops || ($current !== $start && isset($this->terminal[$current]))) {
                continue;
            }
            foreach ($this->out[$current] ?? [] as $edge) {
                $next = $this->to[$edge];
                if (isset($this->startOnly[$next])) {
                    continue;
                }
                if (!isset($depth[$next])) {
                    $depth[$next] = $depth[$current] + 1;
                    $via[$next] = $current;
                    $queue[] = $next;
                } elseif ($depth[$current] + 1 === $depth[$next] && strcmp($this->ids[$current], $this->ids[$via[$next]]) < 0) {
                    $via[$next] = $current;
                }
            }
        }

        $rows = [];
        foreach (array_slice($queue, 1) as $node) {
            $rows[] = ['id' => $this->ids[$node], 'hops' => $depth[$node], 'via' => $this->ids[$via[$node]]];
        }
        usort($rows, static function (array $a, array $b): int {
            $byHops = $a['hops'] <=> $b['hops'];

            return 0 !== $byHops ? $byHops : strcmp($a['id'], $b['id']);
        });

        return $rows;
    }

    private static function nonNegative(mixed $value): ?float
    {
        return (is_int($value) || is_float($value)) && $value >= 0 ? (float) $value : null;
    }
}
