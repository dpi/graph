<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Route;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Route\RouteData::class)]
final class RouteDataTest extends TestCase
{
    public function testData(): void
    {
        $a = new Node\NodeWithProps(new Node\Node(Id\NodeId::of('route-data-test:a')), Props\NodeProps::of());
        $b = new Node\NodeWithProps(new Node\Node(Id\NodeId::of('route-data-test:b')), Props\NodeProps::of());
        $ab = new Edge\EdgeWithProps(Edge\Edge::of($a->node, $b->node), Props\EdgeProps::of(['km' => 1]));
        $data = new Algorithm\Search\Route\RouteData(['id:a' => $a, 'id:b' => $b], ["id:a\0id:b" => $ab]);

        self::assertSame($a, $data->node('id:a'));
        self::assertSame($b, $data->node('id:b'));
        self::assertSame($ab, $data->edge('id:a', 'id:b'));
    }

    public function testMissingNode(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('No data for the node "id:gone"');
        new Algorithm\Search\Route\RouteData()->node('id:gone');
    }

    public function testMissingEdge(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('No data for the edge "id:a" > "id:b"');
        new Algorithm\Search\Route\RouteData()->edge('id:a', 'id:b');
    }

    public function testReversedEdge(): void
    {
        $a = new Node\Node(Id\NodeId::of('route-data-test:a'));
        $b = new Node\Node(Id\NodeId::of('route-data-test:b'));
        $data = new Algorithm\Search\Route\RouteData(edges: ["id:a\0id:b" => new Edge\EdgeWithProps(Edge\Edge::of($a, $b), Props\EdgeProps::of())]);

        $this->expectException(\UnexpectedValueException::class);
        $data->edge('id:b', 'id:a');
    }
}
