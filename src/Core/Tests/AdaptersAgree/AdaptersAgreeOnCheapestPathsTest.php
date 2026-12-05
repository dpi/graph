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
 * Every adapter agrees on cheapestPaths(), the three cheapest: see
 * AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnCheapestPathsTest extends AbstractAdaptersAgree
{
    public function testCheapestPathWeightsAgree(): void
    {
        foreach (array_slice(self::$pairs, 0, 12) as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => array_map(
                static fn (Traversal\Path $p) => round((float) $p->weight, 4),
                $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                    from: $pair->from,
                    to: $pair->to,
                    weightProp: 'distanceKm',
                    limit: 3,
                    maxHops: 7,
                )),
            )), "cheapest {$pair->from}>{$pair->to}");
        }
    }
}
