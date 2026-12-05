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
 * Every adapter agrees on cheapestPaths(), the cheapest one: see
 * AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnTheSingleCheapestPathTest extends AbstractAdaptersAgree
{
    public function testSingleCheapestPathAgrees(): void
    {
        foreach (self::$pairs as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => array_map(
                static fn (Traversal\Path $p) => round((float) $p->weight, 4),
                $s->algorithm(Algorithm\CheapestPaths\CheapestPaths::class)->find(new Algorithm\CheapestPaths\CheapestPathsQuery(
                    from: $pair->from,
                    to: $pair->to,
                    weightProp: 'distanceKm',
                    limit: 1,
                    maxHops: 12,
                )),
            )), "cheapest k=1 {$pair->from}>{$pair->to}");
        }
    }
}
