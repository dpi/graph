<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Id;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function Safe\json_encode;
use function Safe\unserialize;

#[CoversClass(Id\NodeId::class)]
#[CoversClass(Id\NodeIdRepository::class)]
#[CoversClass(Edge\Edge::class)]
#[CoversClass(Edge\EdgeRepository::class)]
final class NodeIdTest extends TestCase
{
    public function testIdentity(): void
    {
        $a = Id\NodeId::of('node-id-test:a');

        self::assertSame($a, Id\NodeId::of('node-id-test:a'));
        self::assertSame($a, Id\NodeId::of($a));
        self::assertNotSame($a, Id\NodeId::of('node-id-test:b'));
        self::assertSame(Id\NodeId::of('5'), Id\NodeId::of(5), 'An int is its string');
        self::assertSame('node-id-test:a', (string) $a);
        self::assertSame('"node-id-test:a"', json_encode($a));
    }

    public function testProperty(): void
    {
        $uuid = Id\NodeId::of('node-id-test:a', 'uuid');

        self::assertSame($uuid, Id\NodeId::of('node-id-test:a', 'uuid'));
        self::assertNotSame($uuid, Id\NodeId::of('node-id-test:a'));
        self::assertNotSame($uuid, Id\NodeId::of('node-id-test:a', 'id'), 'Of the same node in an adapter of `id`, but not the same id');
        self::assertNotSame(Id\NodeId::of('uuid:node-id-test:a'), $uuid, 'Not the value of its string');
        self::assertSame(['node-id-test:a', 'uuid'], [$uuid->value, $uuid->property]);
        self::assertNull(Id\NodeId::of('node-id-test:a')->property);
        self::assertSame('uuid:node-id-test:a', (string) $uuid);
        self::assertSame('{"uuid":"node-id-test:a"}', json_encode($uuid));
    }

    public function testPlainData(): void
    {
        foreach ([Id\NodeId::of('node-id-test:a'), Id\NodeId::of('node-id-test:a', 'uuid'), Id\NodeId::of('5')] as $id) {
            self::assertSame($id, Id\NodeId::fromData($id->toData()));
        }
        self::assertSame('node-id-test:a', Id\NodeId::of('node-id-test:a')->toData());
        self::assertSame(['uuid' => 'node-id-test:a'], Id\NodeId::of('node-id-test:a', 'uuid')->toData());
        self::assertSame(Id\NodeId::of('5'), Id\NodeId::fromData(5));

        foreach ([null, [], ['a' => 'b', 'c' => 'd'], ['b'], ['a' => ['b']], 1.5] as $data) {
            try {
                Id\NodeId::fromData($data);
                self::fail(json_encode($data));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testWeakReference(): void
    {
        $before = Id\NodeIdRepository::count();
        $id = Id\NodeId::of('node-id-test:forgotten');
        self::assertSame($before + 1, Id\NodeIdRepository::count());

        $reference = \WeakReference::create($id);
        unset($id);

        self::assertNull($reference->get());
        self::assertSame($before, Id\NodeIdRepository::count());
        self::assertSame('node-id-test:forgotten', Id\NodeId::of('node-id-test:forgotten')->value, 'Made afresh');
    }

    public function testKeys(): void
    {
        $props = new \SplObjectStorage();
        $props[Id\NodeId::of('node-id-test:a')] = 1;
        $props[Id\NodeId::of('node-id-test:a')] = 2;

        self::assertCount(1, $props);
        self::assertSame(2, $props[Id\NodeId::of('node-id-test:a')]);
    }

    public function testClone(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Id\NodeId::of('node-id-test:a'));
    }

    public function testEdgeId(): void
    {
        $a = new Node\Node(Id\NodeId::of('node-id-test:a'));
        $edge = Edge\Edge::of($a, new Node\Node(Id\NodeId::of('node-id-test:b')));

        self::assertSame($edge, Edge\Edge::of(new Node\Node(Id\NodeId::of('node-id-test:a')), new Node\Node(Id\NodeId::of('node-id-test:b'))));
        self::assertSame($a, $edge->from);
        self::assertSame(Id\NodeId::of('node-id-test:b'), $edge->to->id());
        self::assertNotSame($edge, Edge\Edge::of(new Node\Node(Id\NodeId::of('node-id-test:b')), $a));
        self::assertNotSame(Edge\Edge::of(new Node\Node(Id\NodeId::of('ab')), new Node\Node(Id\NodeId::of('c'))), Edge\Edge::of(new Node\Node(Id\NodeId::of('a')), new Node\Node(Id\NodeId::of('bc'))));
        self::assertNotSame($edge, Edge\Edge::of(new Node\Node(Id\NodeId::of('node-id-test:a', 'uuid')), new Node\Node(Id\NodeId::of('node-id-test:b'))));
        self::assertSame('node-id-test:a -> node-id-test:b', (string) $edge);

        $before = Edge\EdgeRepository::count();
        $reference = \WeakReference::create(Edge\Edge::of(new Node\Node(Id\NodeId::of('node-id-test:x')), new Node\Node(Id\NodeId::of('node-id-test:y'))));
        self::assertNull($reference->get());
        self::assertSame($before, Edge\EdgeRepository::count());
    }

    public function testEdgeSerialize(): void
    {
        $this->expectException(\LogicException::class);
        serialize(Edge\Edge::of(new Node\Node(Id\NodeId::of('node-id-test:a')), new Node\Node(Id\NodeId::of('node-id-test:b'))));
    }

    public function testEdgeUnserialize(): void
    {
        $this->expectException(\LogicException::class);
        unserialize(sprintf('O:%d:"%s":0:{}', strlen(Edge\Edge::class), Edge\Edge::class));
    }
}
