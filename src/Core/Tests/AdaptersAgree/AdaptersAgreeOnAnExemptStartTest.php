<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\AdaptersAgree;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Traversal;

/**
 * Every adapter agrees on a filter that exempts the start: see
 * AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnAnExemptStartTest extends AbstractAdaptersAgree
{
    public function testExemptStartAgrees(): void
    {
        $exempt = new Filter\PathFilter(self::passable()->edges, self::passable()->nodes, exemptStart: true);
        $reference = array_first(self::$stores) ?? self::fail('No stores');

        $asked = 0;
        foreach (self::$graph->nodes() as $node => $props) {
            $from = $node->id();
            if (true !== $props['closed'] || $asked >= 10) {
                continue;
            }
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::hops(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $from,
                    maxHops: 3,
                    filter: $exempt,
                )),
            )), "exempt-start reachable {$from}");

            // an end the filter lets the search reach: some engines enumerate
            // paths, which is slow when there are none
            $reached = $reference->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                from: $from,
                maxHops: 3,
                filter: $exempt,
            ));
            if (0 === count($reached)) {
                continue;
            }
            $to = $reached->ids()[count($reached) - 1];
            $asked++;
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $from,
                to: $to,
                maxHops: 12,
                filter: $exempt,
            ))?->hops()), "exempt-start fewestHops {$from}>{$to}");
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => array_map(
                static fn (Traversal\Path $p) => round((float) $p->weight, 4),
                $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                    from: $from,
                    to: $to,
                    weightProp: 'distanceKm',
                    limit: 3,
                    maxHops: 7,
                    filter: $exempt,
                )),
            )), "exempt-start cheapest {$from}>{$to}");
        }
        self::assertGreaterThan(0, $asked, 'some closed start has a path out');
    }
}
