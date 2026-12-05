<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Route;

use Dpi\Graph\Adapter;
use Dpi\Graph\Traversal;

/**
 * Converts search output (routes, or reachable rows) into results, with one
 * read of the node and edge data for all results.
 */
final class RouteHydrator
{
    /**
     * @param list<Route> $routes
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): RouteData $data
     *   reads the data of the route nodes and edges
     *
     * @return list<Traversal\Path>
     */
    public static function paths(array $routes, \Closure $data): array
    {
        if ([] === $routes) {
            return [];
        }

        $ids = [];
        $edges = [];
        foreach ($routes as $route) {
            foreach ($route->ids as $i => $id) {
                $ids[$id] = true;
                if ($i > 0) {
                    $edges[$route->ids[$i - 1] . "\0" . $id] = [$route->ids[$i - 1], $id];
                }
            }
        }
        $found = $data(array_map(strval(...), array_keys($ids)), array_values($edges));

        return array_map(static function (Route $route) use ($found): Traversal\Path {
            $steps = [];
            for ($i = 1, $n = count($route->ids); $i < $n; $i++) {
                $steps[] = $found->edge($route->ids[$i - 1], $route->ids[$i]);
            }

            return new Traversal\Path(array_map($found->node(...), $route->ids), $steps, $route->weight, $route->cost);
        }, $routes);
    }

    /**
     * @param list<array{id: string, hops: int, via: string}> $rows
     *   from CompactGraph::reachable(), in order
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): RouteData $data
     *   reads the node data
     */
    public static function reached(array $rows, \Closure $data, Adapter\Storage\StorageIds $ids): Traversal\ReachableResult
    {
        $found = [] === $rows ? new RouteData() : $data(array_column($rows, 'id'), []);

        return Traversal\ReachableResult::of(array_map(
            static fn (array $row): array => ['node' => $found->node($row['id']), 'hops' => $row['hops'], 'via' => $ids->id($row['via'])],
            $rows,
        ));
    }
}
