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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Source\Bench\GraphGenerator::class)]
final class GraphGeneratorTest extends TestCase
{
    public function testGraph(): void
    {
        $graph = new Source\Bench\GraphGenerator(20, degree: 3, seed: 2, window: 4);

        self::assertSame(20, $graph->nodeCount());
        self::assertSame(60, $graph->edgeCount());
        self::assertSame([], iterator_to_array($graph->paths()));
        self::assertCount(20, iterator_to_array($graph->nodes(), false));

        $edges = 0;
        foreach ($graph->edges() as $edge => $props) {
            $from = (int) substr($edge->from->id()->value, 1);
            $to = (int) substr($edge->to->id()->value, 1);
            $offset = min(abs($to - $from), 20 - abs($to - $from));
            self::assertNotSame($from, $to, 'No edge to the same node');
            self::assertLessThanOrEqual(4, $offset, 'Edges stay within the window');
            self::assertSame(['distanceKm', 'minutes', 'toll', 'open'], array_keys($props->toArray()));
            ++$edges;
        }
        self::assertSame(60, $edges);
    }

    /**
     * Each pair is joined by a walk along neighbours. The same seed gives the
     * same pairs.
     */
    public function testPairs(): void
    {
        $graph = new Source\Bench\GraphGenerator(20, degree: 1, window: 4);
        $pairs = $graph->pairs(4, 1);

        self::assertCount(4, $pairs);
        foreach ($pairs as $pair) {
            $from = (int) substr($pair->from->value, 1);
            self::assertSame($graph->id($graph->neighbour($from, 0)), $pair->to);
        }
        self::assertEquals($pairs, (new Source\Bench\GraphGenerator(20, degree: 1, window: 4))->pairs(4, 1));
        self::assertSame(Id\NodeId::of('N3'), $graph->id(3));
    }

    /**
     * @return iterable<string, array{0: int, 1: int, 2: int}>
     */
    public static function invalid(): iterable
    {
        yield 'one node' => [1, 1, 1];
        yield 'no degree' => [2, 0, 1];
        yield 'no window' => [2, 1, 0];
    }

    #[DataProvider('invalid')]
    public function testInvalid(int $nodes, int $degree, int $window): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Source\Bench\GraphGenerator($nodes, $degree, window: $window);
    }
}
