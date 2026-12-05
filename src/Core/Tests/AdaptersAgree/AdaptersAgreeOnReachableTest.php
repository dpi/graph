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
 * Every adapter agrees on reachable(): see AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnReachableTest extends AbstractAdaptersAgree
{
    public function testReachableAgrees(): void
    {
        foreach (array_slice(self::$pairs, 0, 10) as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::steps(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $pair->from,
                    maxHops: 3,
                    filter: self::passable(),
                )),
            )), "reachable {$pair->from}");
        }
    }

    /**
     * reachable() against the direction of the edges, with terminals, agrees.
     */
    public function testReachableTerminalsAgree(): void
    {
        foreach (array_slice(self::$pairs, 0, 10) as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::steps(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $pair->to,
                    maxHops: 3,
                    filter: new Filter\PathFilter(edges: [Filter\Condition::eq('open', true)]),
                    direction: Traversal\Direction::In,
                    terminals: new Filter\Terminals(Filter\Condition::eq('closed', true)),
                )),
            )), "reachable against the edges {$pair->to}");
        }
    }

    /**
     * reachable() with passes agrees.
     */
    public function testReachablePassesAgree(): void
    {
        $open = Filter\Selector::ofProps(['closed' => false]);
        foreach (array_slice(self::$pairs, 0, 10) as $pair) {
            // through open nodes alone, and a node of the pair stops the search
            // too
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::steps(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $pair->from,
                    maxHops: 3,
                    filter: null,
                    direction: Traversal\Direction::Out,
                    terminals: Filter\Terminals::ofSelectors(Filter\Selector::ofProps(['name' => 'Node ' . substr($pair->to->value, 1)]))->passingOnly($open),
                )),
            )), "reachable through passes {$pair->from}");
            // no passes: one hop
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::steps(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $pair->from,
                    maxHops: 3,
                    filter: null,
                    direction: Traversal\Direction::In,
                    terminals: Filter\Terminals::ofSelectors()->passingOnly(),
                )),
            )), "reachable passing nothing {$pair->from}");
        }
    }
}
