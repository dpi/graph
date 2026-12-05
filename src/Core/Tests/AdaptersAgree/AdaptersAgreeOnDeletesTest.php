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
 * Every adapter agrees on deleteNode() and disconnect(): see
 * AbstractAdaptersAgree.
 */
final class AdaptersAgreeOnDeletesTest extends AbstractAdaptersAgree
{
    /**
     * Every store gets the same deletes, then the same questions again.
     */
    public function testDeletesAgree(): void
    {
        $i = 0;
        foreach (self::$graph->nodes() as $node => $_) {
            $id = $node->id();
            if (0 === $i++ % 50) {
                $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->deleteNode($id)), "deleteNode {$id}");
            }
        }
        $i = 0;
        foreach (self::$graph->edges() as $edge => $_) {
            [$from, $to] = [$edge->from->id(), $edge->to->id()];
            if (0 === $i++ % 97) {
                $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->disconnect($from, $to)), "disconnect {$from}>{$to}");
            }
        }

        foreach (self::$pairs as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => $s->algorithm(Algorithm\FewestHops\FewestHops::class)->find(new Algorithm\FewestHops\FewestHopsQuery(
                from: $pair->from,
                to: $pair->to,
                maxHops: 12,
            ))?->hops()), "fewestHops after deletes {$pair->from}>{$pair->to}");
        }
        foreach (array_slice(self::$pairs, 0, 10) as $pair) {
            $this->assertAllEqual($this->ask(static fn (GraphStoreInterface $s) => self::hops(
                $s->algorithm(Algorithm\Reachable\Reachable::class)->find(new Algorithm\Reachable\ReachableQuery(
                    from: $pair->from,
                    maxHops: 3,
                )),
            )), "reachable after deletes {$pair->from}");
        }
    }
}
