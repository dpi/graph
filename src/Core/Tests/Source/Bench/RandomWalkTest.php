<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source\Bench;

use Dpi\Graph\Id;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source\Bench\RandomWalk::class)]
#[CoversClass(Source\Endpoints::class)]
final class RandomWalkTest extends TestCase
{
    /**
     * Each pair is joined by a walk. The same seed gives the same pairs.
     */
    public function testPairs(): void
    {
        $out = ['a' => ['b'], 'b' => ['c'], 'c' => ['a']];
        $pairs = Source\Bench\RandomWalk::pairs($out, 1, 5, 1);

        self::assertCount(5, $pairs);
        foreach ($pairs as $pair) {
            self::assertSame($out[$pair->from->value][0], $pair->to->value);
        }
        self::assertEquals($pairs, Source\Bench\RandomWalk::pairs($out, 1, 5, 1));
    }

    /**
     * Converts an int array key back to a string node id.
     */
    public function testIntIds(): void
    {
        $pair = Source\Bench\RandomWalk::pairs([1 => ['2']], 1, 1, 1)[0];

        self::assertSame(Id\NodeId::of('1'), $pair->from);
        self::assertSame(Id\NodeId::of('2'), $pair->to);
    }

    public function testNoEdges(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The graph has no edges to walk');
        Source\Bench\RandomWalk::pairs([], 1, 1, 1);
    }

    /**
     * Throws when every walk returns to the start node.
     */
    public function testOnlyLoops(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot find node pairs joined by a walk');
        Source\Bench\RandomWalk::pairs(['a' => ['b'], 'b' => ['a']], 1, 1, 2);
    }
}
