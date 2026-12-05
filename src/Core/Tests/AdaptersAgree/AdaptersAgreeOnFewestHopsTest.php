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

/**
 * Every adapter agrees on fewestHops(): see AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnFewestHopsTest extends AbstractAdaptersAgree
{
    /**
     * There is more than one adapter to compare.
     */
    public function testAdapters(): void
    {
        self::assertGreaterThanOrEqual(2, count(self::$stores));
    }

    public function testFewestHopsAgree(): void
    {
        foreach (self::$pairs as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $pair->from,
                to: $pair->to,
                maxHops: 12,
            ))?->hops()), "fewestHops {$pair->from}>{$pair->to}");
        }
    }

    public function testFewestHopsFilterAgree(): void
    {
        foreach (self::$pairs as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $pair->from,
                to: $pair->to,
                maxHops: 12,
                filter: self::passable(),
            ))?->hops()), "filtered fewestHops {$pair->from}>{$pair->to}");
        }
    }

    /**
     * Every fewestHops() path is a real path that obeys the filter.
     */
    public function testFewestHopsFilterPaths(): void
    {
        foreach (self::$stores as $name => $store) {
            foreach (self::$pairs as $pair) {
                $path = $store->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                    from: $pair->from,
                    to: $pair->to,
                    maxHops: 12,
                    filter: self::passable(),
                ));
                if (null === $path) {
                    continue;
                }
                $ids = $path->ids();
                self::assertSame([$pair->from, $pair->to], [array_first($ids), array_last($ids)], $name);
                foreach ($path->edges as $i => $edge) {
                    self::assertSame([$path->ids()[$i], $path->ids()[$i + 1]], [$edge->id->from->id(), $edge->id->to->id()], "{$name}: edges join the nodes");
                    self::assertTrue(true === $edge->props['open'] && true !== $edge->props['toll'], "{$name}: edge obeys the filter");
                }
                foreach ($path->nodes as $node) {
                    self::assertFalse($node->props['closed'], "{$name}: node obeys the filter");
                }
            }
        }
    }
}
