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

#[CoversClass(Node\Node::class)]
#[CoversClass(Node\NodeWithProps::class)]
final class NodeTest extends TestCase
{
    public function testNode(): void
    {
        $id = Id\NodeId::of('node-test:a');
        $props = Props\NodeProps::of(['name' => 'A']);

        self::assertTrue(Node\Node::applies($id, $props));
        self::assertSame($id, Node\Node::fromStored($id, $props)->id());
        self::assertSame('node-test:a', (string) new Node\Node($id));
    }

    /**
     * toArray() adds the id to the properties. withProps() keeps the same node.
     */
    public function testWithProps(): void
    {
        $node = new Node\Node(Id\NodeId::of('node-test:a'));
        $withProps = new Node\NodeWithProps($node, Props\NodeProps::of(['name' => 'A']));

        self::assertSame(['name' => 'A', 'id' => 'node-test:a'], $withProps->toArray());

        $renamed = $withProps->withProps(Props\NodeProps::of(['name' => 'B']));
        self::assertSame($node, $renamed->node);
        self::assertSame(['name' => 'B', 'id' => 'node-test:a'], $renamed->toArray());
    }
}
