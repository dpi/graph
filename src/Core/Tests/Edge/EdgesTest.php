<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Edge;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Edge\Edges::class)]
#[CoversClass(Edge\EdgeWithProps::class)]
final class EdgesTest extends TestCase
{
    public function testMap(): void
    {
        $map = Edge\Edges::of(Tests\Fixture\Edges::of([['edges-test:a', 'edges-test:b', ['km' => 1]], ['edges-test:b', 'edges-test:c']]));
        $ab = self::edge('edges-test:a', 'edges-test:b');
        $bc = self::edge('edges-test:b', 'edges-test:c');
        $none = self::edge('edges-test:c', 'edges-test:a');

        self::assertCount(2, $map);
        self::assertSame([$ab, $bc], $map->ids());
        self::assertTrue($map->has($ab));
        self::assertFalse(isset($map[$none]));
        self::assertSame(['km' => 1], $map[$ab]->toArray());
        $iterated = [];
        foreach ($map as $edge => $props) {
            $iterated[] = [$edge, $props->toArray()];
        }
        self::assertSame([[$ab, ['km' => 1]], [$bc, []]], $iterated);
        self::assertSame($ab, $map->get($ab)?->id);
        self::assertNull($map->get($none));
        self::assertSame([
            ['km' => 1, 'from' => 'edges-test:a', 'to' => 'edges-test:b'],
            ['from' => 'edges-test:b', 'to' => 'edges-test:c'],
        ], $map->toArray());

        $copy = clone $map;
        unset($map[$ab]);
        self::assertSame([$bc], $map->ids());
        self::assertSame([$ab, $bc], $copy->ids(), 'The clone keeps the entries');
    }

    public function testMissing(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage('No edge "edges-test:a -> edges-test:b"');
        new Edge\Edges()[self::edge('edges-test:a', 'edges-test:b')];
    }

    public function testInvalidKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $map = new Edge\Edges();
        // @phpstan-ignore offsetAssign.dimType
        $map[Id\NodeId::of('edges-test:a')] = Props\EdgeProps::of();
    }

    private static function edge(string $from, string $to): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node(Id\NodeId::of($from)), new Node\Node(Id\NodeId::of($to)));
    }
}
