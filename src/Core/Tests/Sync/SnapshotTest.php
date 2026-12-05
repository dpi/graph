<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Sync;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Sync;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sync\Snapshot::class)]
final class SnapshotTest extends TestCase
{
    private GraphStoreInterface $store;

    #[\Override]
    protected function setUp(): void
    {
        // The adapter is never saved, so the graph stays in memory.
        $this->store = new AdapterGraphStore(new Adapter\File\FileAdapter(sys_get_temp_dir() . '/graph-snapshot-' . bin2hex(random_bytes(4))));
    }

    public function testEmptyGraph(): void
    {
        $snapshot = Sync\Snapshot::read($this->store, self::manifest('A', ['A']));

        self::assertSame('A', $snapshot->origin->value);
        self::assertSame([], $snapshot->nodes()->toArray());
        self::assertSame([], Tests\Fixture\Edges::values($snapshot->edges()));
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('A')));
        self::assertNull($snapshot->node(Id\NodeId::of('A')));
        self::assertTrue($snapshot->manifest()->isEmpty());
    }

    public function testOriginNodes(): void
    {
        $this->origin();

        $snapshot = Sync\Snapshot::read($this->store, self::manifest('A', ['A']));

        self::assertEqualsCanonicalizing(['A', 'B', 'C', 'P', 'D'], array_keys($snapshot->nodes()->toArray()), 'The nodes of the origin, at any depth and in either direction, and the nodes their origin edges reach');
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('E')), 'An edge of another origin is not followed');
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('F')), 'Edges of a node of another origin are not read');
        self::assertEqualsCanonicalizing([
            ['A', 'B', ['origins' => ['A']]],
            ['B', 'C', ['origins' => ['A']]],
            ['P', 'A', ['origins' => ['A']]],
            ['C', 'D', ['origins' => ['A']]],
            ['B', 'E', ['origins' => ['Z']]],
        ], Tests\Fixture\Edges::values($snapshot->edges()));
        self::assertSame(['n' => 1, 'origins' => ['A']], $snapshot->node(Id\NodeId::of('B'))?->toArray());
        self::assertSame(['origins' => ['A']], $snapshot->edge(Id\NodeId::of('P'), Id\NodeId::of('A'))?->toArray());
        self::assertNull($snapshot->edge(Id\NodeId::of('D'), Id\NodeId::of('F')));
    }

    public function testManifest(): void
    {
        $this->origin();

        $manifest = Sync\Snapshot::read($this->store, self::manifest('A', ['A']))->manifest();

        self::assertSame('A', $manifest->origin->value);
        self::assertEqualsCanonicalizing(['A', 'B', 'C', 'P'], array_keys($manifest->nodes()->toArray()));
        self::assertSame(['n' => 1], $manifest->node(Id\NodeId::of('B'))?->toArray(), 'Without origins');
        self::assertEqualsCanonicalizing([
            ['A', 'B', []],
            ['B', 'C', []],
            ['P', 'A', []],
            ['C', 'D', []],
        ], Tests\Fixture\Edges::values($manifest->edges()));
    }

    public function testManifestNodes(): void
    {
        $this->store->upsertNode(Id\NodeId::of('X'), Props\NodeProps::of(['origins' => ['Z']]));
        $this->store->upsertNode(Id\NodeId::of('W'), Props\NodeProps::of());
        $this->store->connect(Id\NodeId::of('X'), Id\NodeId::of('W'), Props\EdgeProps::of());

        $snapshot = Sync\Snapshot::read($this->store, self::manifest('A', ['A', 'X', 'N']));

        self::assertSame(['origins' => ['Z']], $snapshot->node(Id\NodeId::of('X'))?->toArray(), 'A manifest node of another origin');
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('N')), 'A manifest node not in the graph');
        self::assertSame([['X', 'W', []]], Tests\Fixture\Edges::values($snapshot->edges()));
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('W')), 'An edge without the origin is not followed');
    }

    public function testManifestEdges(): void
    {
        $this->store->upsertNode(Id\NodeId::of('X'), Props\NodeProps::of());
        $this->store->upsertNode(Id\NodeId::of('Y'), Props\NodeProps::of(['origins' => ['Z']]));
        $this->store->connect(Id\NodeId::of('X'), Id\NodeId::of('Y'), Props\EdgeProps::of(['origins' => ['Z']]));
        $manifest = self::manifest('A', ['A']);
        $manifest->addEdge(Id\NodeId::of('X'), Id\NodeId::of('Y'), Props\EdgeProps::of());
        $manifest->addEdge(Id\NodeId::of('A'), Id\NodeId::of('GONE'), Props\EdgeProps::of());

        $snapshot = Sync\Snapshot::read($this->store, $manifest);

        self::assertTrue($snapshot->hasNode(Id\NodeId::of('X')));
        self::assertTrue($snapshot->hasNode(Id\NodeId::of('Y')));
        self::assertFalse($snapshot->hasNode(Id\NodeId::of('GONE')));
        self::assertSame(['origins' => ['Z']], $snapshot->edge(Id\NodeId::of('X'), Id\NodeId::of('Y'))?->toArray(), 'A manifest edge is read from any start node');
    }

    /**
     * Writes a graph where origin A owns A, B, C and P.
     *
     * A -> B -> C is a chain of origin edges, P -> A an origin edge into A, and
     * C -> D an origin edge to D of origin Z. B -> E is an edge of origin Z,
     * and D -> F is an origin edge from a node A does not own.
     */
    private function origin(): void
    {
        foreach (['A' => ['A'], 'B' => ['A'], 'C' => ['A'], 'P' => ['A'], 'D' => ['Z'], 'E' => ['Z'], 'F' => ['A']] as $id => $origins) {
            $this->store->upsertNode(Id\NodeId::of($id), Props\NodeProps::of('B' === $id ? ['n' => 1, 'origins' => $origins] : ['origins' => $origins]));
        }
        foreach ([['A', 'B', 'A'], ['B', 'C', 'A'], ['P', 'A', 'A'], ['C', 'D', 'A'], ['B', 'E', 'Z'], ['D', 'F', 'A']] as [$from, $to, $origin]) {
            $this->store->connect(Id\NodeId::of($from), Id\NodeId::of($to), Props\EdgeProps::of(['origins' => [$origin]]));
        }
    }

    /**
     * @param list<string> $nodes
     */
    private static function manifest(string $origin, array $nodes): Sync\Manifest
    {
        $manifest = new Sync\Manifest(Id\NodeId::of($origin));
        foreach ($nodes as $id) {
            $manifest->addNode(new Node\Node(Id\NodeId::of($id)), Props\NodeProps::of());
        }

        return $manifest;
    }
}
