<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Sync;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Sync;
use Dpi\Graph\Tests;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sync\Manifest::class)]
#[CoversClass(Sync\Snapshot::class)]
#[CoversClass(Sync\Plan::class)]
#[CoversClass(Sync\Origins::class)]
final class SyncTest extends TestCase
{
    private AdapterGraphStore $graph;

    protected function setUp(): void
    {
        $this->graph = new AdapterGraphStore(new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])));
        $this->graph->ensureSchema();
    }

    /**
     * An empty graph gets everything created, except the edges to nodes the
     * graph lacks.
     */
    public function testCreate(): void
    {
        $plan = $this->sync($this->article(['label' => 'Hello']));

        self::assertSame([[Sync\ChangeType::Create, 'A'], [Sync\ChangeType::Create, 'url:a']], self::nodeChanges($plan));
        self::assertSame([[Sync\ChangeType::Create, 'url:a', 'A']], self::edgeChanges($plan));
        // T is not in the graph
        self::assertSame([['A', 'T', ['field' => 'ref']]], Tests\Fixture\Edges::values($plan->skipped()));

        self::assertSame(['label' => 'Hello', 'origins' => ['A']], $this->graph->loadNode(Id\NodeId::of('A'))?->props->toArray());
        self::assertSame([['url:a', 'A', ['field' => 'canonical', 'origins' => ['A']]]], Tests\Fixture\Edges::values($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('A'),
            direction: Traversal\Direction::In,
        ))));
    }

    /**
     * Applying the same manifest again changes nothing.
     */
    public function testNoChange(): void
    {
        $this->graph->upsertNode(Id\NodeId::of('T'), Props\NodeProps::of());
        $this->sync($this->article(['label' => 'Hello']));

        $again = Sync\Plan::between(Sync\Snapshot::read($this->graph, $this->article(['label' => 'Hello'])), $this->article(['label' => 'Hello']));

        self::assertTrue($again->isEmpty());
        self::assertCount(0, $again->skipped());
    }

    /**
     * The snapshot manifest is the manifest that was applied.
     */
    public function testSnapshotManifest(): void
    {
        $this->graph->upsertNode(Id\NodeId::of('T'), Props\NodeProps::of());
        $wanted = $this->article(['label' => 'Hello']);
        $this->sync($wanted);

        $had = Sync\Snapshot::read($this->graph, new Sync\Manifest(Id\NodeId::of('A')))->manifest();

        self::assertEquals($wanted->nodes()->toArray(), $had->nodes()->toArray());
        self::assertEqualsCanonicalizing(Tests\Fixture\Edges::values($wanted->edges()), Tests\Fixture\Edges::values($had->edges()));
    }

    /**
     * A property the node no longer has is removed, keeping every edge.
     */
    public function testRemovedProperty(): void
    {
        $this->graph->upsertNode(Id\NodeId::of('T'), Props\NodeProps::of());
        $this->graph->upsertNode(Id\NodeId::of('Y'), Props\NodeProps::of(['origins' => ['Y']]));
        $this->sync($this->article(['label' => 'Hello', 'published_fr' => true]));
        // an edge into A from another origin
        $this->graph->connect(Id\NodeId::of('Y'), Id\NodeId::of('A'), Props\EdgeProps::of(['field' => 'ref', 'origins' => ['Y']]));

        $plan = $this->sync($this->article(['label' => 'Bonjour']));

        $update = $plan->nodes(Sync\ChangeType::Update)[0] ?? null;
        self::assertInstanceOf(Sync\NodeChange::class, $update);
        self::assertSame(['published_fr'], $update->removes);
        self::assertSame(['label' => 'Bonjour', 'origins' => ['A']], $this->graph->loadNode(Id\NodeId::of('A'))?->props->toArray());
        self::assertEqualsCanonicalizing(['url:a', 'Y'], array_column(Tests\Fixture\Edges::values($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('A'),
            direction: Traversal\Direction::In,
        ))), 0));
        self::assertSame(['T'], array_column(Tests\Fixture\Edges::values($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('A'),
        ))), 1));
    }

    /**
     * What the origin no longer leads to is deleted.
     */
    public function testDelete(): void
    {
        $this->sync($this->article(['label' => 'Hello']));

        // the entity was deleted
        $plan = $this->sync(new Sync\Manifest(Id\NodeId::of('A')));

        self::assertSame([[Sync\ChangeType::Delete, 'A'], [Sync\ChangeType::Delete, 'url:a']], self::nodeChanges($plan));
        self::assertNull($this->graph->loadNode(Id\NodeId::of('A')));
        self::assertNull($this->graph->loadNode(Id\NodeId::of('url:a')));
    }

    /**
     * A shared node stays until the last origin of the node leaves.
     */
    public function testSharedNode(): void
    {
        foreach (['A', 'B'] as $origin) {
            $wanted = new Sync\Manifest(Id\NodeId::of($origin));
            $wanted->addNode(new Node\Node(Id\NodeId::of($origin)), Props\NodeProps::of());
            $wanted->addNode(new Node\Node(Id\NodeId::of('remote:video')), Props\NodeProps::of(['url' => 'https://example.com/video']));
            $wanted->addEdge(Id\NodeId::of($origin), Id\NodeId::of('remote:video'), Props\EdgeProps::of(['field' => 'body']));
            $this->sync($wanted);
        }
        self::assertSame(Id\NodeId::list(['A', 'B']), Sync\Origins::of($this->graph->loadNode(Id\NodeId::of('remote:video'))->props ?? []));

        $plan = $this->sync(new Sync\Manifest(Id\NodeId::of('A')));

        $video = array_first(array_filter($plan->nodes(), static fn (Sync\NodeChange $change): bool => 'remote:video' === $change->id->value));
        self::assertNotNull($video);
        self::assertSame(Sync\ChangeType::Update, $video->type);
        self::assertSame(['url' => 'https://example.com/video', 'origins' => ['B']], $this->graph->loadNode(Id\NodeId::of('remote:video'))?->props->toArray());
        self::assertSame([[Sync\ChangeType::Delete, 'A', 'remote:video']], self::edgeChanges($plan));

        $this->sync(new Sync\Manifest(Id\NodeId::of('B')));
        self::assertNull($this->graph->loadNode(Id\NodeId::of('remote:video')));
    }

    /**
     * A node of no origin is merged into, but never stripped.
     */
    public function testUnownedNode(): void
    {
        // seeded without origins
        $this->graph->upsertNode(Id\NodeId::of('file:a'), Props\NodeProps::of(['present' => true, 'size' => 10]));

        $wanted = new Sync\Manifest(Id\NodeId::of('A'));
        $wanted->addNode(new Node\Node(Id\NodeId::of('A')), Props\NodeProps::of());
        $wanted->addNode(new Node\Node(Id\NodeId::of('file:a')), Props\NodeProps::of(['uri' => 'public://a']));
        $wanted->addEdge(Id\NodeId::of('A'), Id\NodeId::of('file:a'), Props\EdgeProps::of(['field' => 'body']));
        $plan = $this->sync($wanted);

        self::assertSame([], $plan->nodes(Sync\ChangeType::Update)[0]->removes);
        self::assertEquals(['present' => true, 'size' => 10, 'uri' => 'public://a', 'origins' => ['A']], $this->graph->loadNode(Id\NodeId::of('file:a'))?->props->toArray());
    }

    /**
     * The edge properties are replaced when the manifest is the only origin of
     * the edge.
     */
    public function testEdgePropsReplaced(): void
    {
        $this->graph->upsertNode(Id\NodeId::of('T'), Props\NodeProps::of());
        $this->sync($this->article(['label' => 'Hello']));
        $wanted = $this->article(['label' => 'Hello']);
        $wanted->addEdge(Id\NodeId::of('A'), Id\NodeId::of('T'), Props\EdgeProps::of(['field' => 'other']));
        // a property nothing wants any more
        $this->graph->connect(Id\NodeId::of('A'), Id\NodeId::of('T'), Props\EdgeProps::of(['latest' => true]));

        $plan = $this->sync($wanted);

        $edge = $plan->edges(Sync\ChangeType::Update)[0] ?? null;
        self::assertInstanceOf(Sync\EdgeChange::class, $edge);
        self::assertSame(['latest'], $edge->removes);
        self::assertSame([['A', 'T', ['field' => 'other', 'origins' => ['A']]]], Tests\Fixture\Edges::values($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
            ids: Id\NodeId::of('A'),
        ))));
    }

    /**
     * Origins cannot be set in a manifest.
     */
    public function testManifestOrigins(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Sync\Manifest(Id\NodeId::of('A')))->addNode(new Node\Node(Id\NodeId::of('A')), Props\NodeProps::of(['origins' => ['B']]));
    }

    /**
     * An article: the article node, the URL of the article page leading to the
     * node, and a reference to T.
     *
     * @param array<string,mixed> $props
     */
    private function article(array $props): Sync\Manifest
    {
        $wanted = new Sync\Manifest(Id\NodeId::of('A'));
        $wanted->addNode(new Node\Node(Id\NodeId::of('A')), Props\NodeProps::of($props));
        $wanted->addNode(new Node\Node(Id\NodeId::of('url:a')), Props\NodeProps::of(['url' => 'https://example.com/a']));
        $wanted->addEdge(Id\NodeId::of('url:a'), Id\NodeId::of('A'), Props\EdgeProps::of(['field' => 'canonical']));
        $wanted->addEdge(Id\NodeId::of('A'), Id\NodeId::of('T'), Props\EdgeProps::of(['field' => 'ref']));

        return $wanted;
    }

    private function sync(Sync\Manifest $wanted): Sync\Plan
    {
        $plan = Sync\Plan::between(Sync\Snapshot::read($this->graph, $wanted), $wanted);
        $plan->apply($this->graph);

        return $plan;
    }

    /**
     * @return list<array{Sync\ChangeType, string}>
     */
    private static function nodeChanges(Sync\Plan $plan): array
    {
        return array_map(static fn (Sync\NodeChange $change): array => [$change->type, $change->id->value], $plan->nodes());
    }

    /**
     * @return list<array{Sync\ChangeType, string, string}>
     */
    private static function edgeChanges(Sync\Plan $plan): array
    {
        return array_map(static fn (Sync\EdgeChange $change): array => [$change->type, $change->from->value, $change->to->value], $plan->edges());
    }
}
