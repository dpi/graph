<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Node\Nodes::class)]
final class NodesTest extends TestCase
{
    public function testMap(): void
    {
        $a = Id\NodeId::of('nodes-test:a');
        $b = Id\NodeId::of('nodes-test:b');
        $map = Node\Nodes::fromArray(['nodes-test:a' => ['name' => 'A'], 'nodes-test:b' => []]);

        self::assertCount(2, $map);
        self::assertSame([$a, $b], $map->ids());
        self::assertSame([$a, $b], array_map(static fn (Node\NodeInterface $node): Id\NodeId => $node->id(), $map->nodes()));
        self::assertSame($a, $map->node($a)?->id());
        self::assertNull($map->node(Id\NodeId::of('nodes-test:none')));
        self::assertTrue($map->has(new Node\Node($a)));
        self::assertTrue(isset($map[$b]));
        self::assertSame('A', $map[$a]['name']);
        self::assertSame(['nodes-test:a' => ['name' => 'A'], 'nodes-test:b' => []], $map->toArray());

        $copy = clone $map;
        unset($map[new Node\Node($a)]);
        self::assertSame([$b], $map->ids());
        self::assertSame([$a, $b], $copy->ids(), 'The clone keeps the entries');
        self::assertSame([$b], Node\Nodes::of($map)->ids());
    }

    public function testMissing(): void
    {
        $this->expectException(\OutOfBoundsException::class);
        $this->expectExceptionMessage('No node "nodes-test:none"');
        new Node\Nodes()[Id\NodeId::of('nodes-test:none')];
    }

    /**
     * Setting a node with a node id as the key throws.
     */
    public function testSetById(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $map = new Node\Nodes();
        $map[Id\NodeId::of('nodes-test:a')] = Props\NodeProps::of();
    }

    public function testInvalidKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $map = new Node\Nodes();
        // @phpstan-ignore unset.offset
        unset($map['nodes-test:a']);
    }
}
