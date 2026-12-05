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
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Traversal;

/**
 * Every adapter agrees on cheapestPaths() with a filter and a cost cap: see
 * AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnCheapestPathsWithAFilterTest extends AbstractAdaptersAgree
{
    /**
     * The cheapest paths' weights agree with a filter and a cost cap.
     */
    public function testCheapestPathsFilterCostCapAgree(): void
    {
        foreach (array_slice(self::$pairs, 0, 12) as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => array_map(
                static fn (Traversal\Path $p) => [round((float) $p->weight, 4), round((float) $p->cost, 4)],
                $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                    from: $pair->from,
                    to: $pair->to,
                    weightProp: 'distanceKm',
                    costCap: new Algorithm\CheapestPaths\CostCap(prop: 'minutes', max: 200),
                    limit: 3,
                    maxHops: 7,
                    filter: self::passable(),
                )),
            )), "cheapest+filter+cap {$pair->from}>{$pair->to}");
        }
    }
}
