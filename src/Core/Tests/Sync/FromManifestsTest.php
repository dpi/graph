<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Sync;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Sync;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversTrait(Sync\FromManifests::class)]
final class FromManifestsTest extends TestCase
{
    public function testDefaultPolicy(): void
    {
        self::assertInstanceOf(Sync\LastWins::class, self::source([])->propsMerge());
    }

    public function testNodesEdges(): void
    {
        $source = self::source([self::link('A', 'B'), self::link('B', 'A')]);

        self::assertSame([
            'A' => ['origins' => ['A']],
            'B' => ['origins' => ['B']],
        ], Node\Nodes::of($source->nodes())->toArray());
        self::assertSame([
            ['A', 'B', ['field' => 'ref', 'origins' => ['A']]],
            ['B', 'A', ['field' => 'ref', 'origins' => ['B']]],
        ], Tests\Fixture\Edges::values($source->edges()));
    }

    public function testEdgesFirst(): void
    {
        $source = self::source([self::link('A', 'B'), self::link('B', 'A')]);

        self::assertSame([
            ['A', 'B', ['field' => 'ref', 'origins' => ['A']]],
            ['B', 'A', ['field' => 'ref', 'origins' => ['B']]],
        ], Tests\Fixture\Edges::values($source->edges()));
        self::assertTrue($source->has(Id\NodeId::of('A')));
    }

    public function testEdgesBeforeNodes(): void
    {
        $source = self::source([self::link('A', 'B'), self::link('B', 'A')]);

        self::assertSame(0, $source->edgeCount());
        self::assertFalse($source->has(Id\NodeId::of('A')));

        foreach ($source->nodes() as $_) {
            // Runs nodes().
        }

        self::assertSame(2, $source->edgeCount());
        self::assertTrue($source->has(Id\NodeId::of('A')));
        self::assertFalse($source->has(Id\NodeId::of('C')));
    }

    public function testNodesRereads(): void
    {
        $source = self::source([self::link('A', 'B'), self::link('B', 'A')]);

        $first = Node\Nodes::of($source->nodes())->toArray();

        self::assertSame($first, Node\Nodes::of($source->nodes())->toArray());
    }

    public function testPaths(): void
    {
        self::assertSame([], iterator_to_array(self::source([self::link('A', 'B')])->paths()));
    }

    public function testPairs(): void
    {
        $source = self::source([self::link('A', 'B'), self::link('B', 'A')]);

        $pairs = $source->pairs(3, 1);

        self::assertCount(3, $pairs);
        foreach ($pairs as $pair) {
            self::assertContains([$pair->from->value, $pair->to->value], [['A', 'B'], ['B', 'A']]);
        }
        self::assertEquals($pairs, $source->pairs(3, 1), 'The same pairs every time');
    }

    /**
     * @param list<Sync\Manifest> $manifests
     */
    private static function source(array $manifests): Tests\Double\ManifestListSource
    {
        return new Tests\Double\ManifestListSource($manifests);
    }

    /**
     * A node, and an edge from the node to another.
     */
    private static function link(string $id, string $to): Sync\Manifest
    {
        $manifest = new Sync\Manifest(Id\NodeId::of($id));
        $manifest->addNode(new Node\Node(Id\NodeId::of($id)), Props\NodeProps::of());
        $manifest->addEdge(Id\NodeId::of($id), Id\NodeId::of($to), Props\EdgeProps::of(['field' => 'ref']));

        return $manifest;
    }
}
