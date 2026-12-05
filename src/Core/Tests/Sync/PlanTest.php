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

#[CoversClass(Sync\Plan::class)]
#[CoversClass(Sync\NodeChange::class)]
#[CoversClass(Sync\EdgeChange::class)]
final class PlanTest extends TestCase
{
    private GraphStoreInterface $store;

    #[\Override]
    protected function setUp(): void
    {
        // The adapter is never saved, so the graph stays in memory.
        $this->store = new AdapterGraphStore(new Adapter\File\FileAdapter(sys_get_temp_dir() . '/graph-plan-' . bin2hex(random_bytes(4))));
    }

    public function testCreate(): void
    {
        $plan = $this->sync(self::manifest('A', ['A' => ['title' => 'A'], 'B' => ['url' => '/b']], [['A', 'B', ['field' => 'ref']]]));

        self::assertCount(3, $plan);
        self::assertFalse($plan->isEmpty());
        self::assertSame([Sync\ChangeType::Create, Sync\ChangeType::Create], array_map(static fn (Sync\NodeChange $op): Sync\ChangeType => $op->type, $plan->nodes()));
        self::assertSame($plan->nodes(), $plan->nodes(Sync\ChangeType::Create));
        self::assertSame([], $plan->nodes(Sync\ChangeType::Update));
        self::assertNull($plan->nodes()[0]->before);
        self::assertSame('A', $plan->edges()[0]->from->value);
        self::assertSame('B', $plan->edges()[0]->to->value);
        self::assertSame([
            'A' => ['title' => 'A', 'origins' => ['A']],
            'B' => ['url' => '/b', 'origins' => ['A']],
        ], $this->nodes());
        self::assertSame([['A', 'B', ['field' => 'ref', 'origins' => ['A']]]], $this->edges());
    }

    public function testNoChange(): void
    {
        $manifest = self::manifest('A', ['A' => ['title' => 'A'], 'B' => []], [['A', 'B', ['field' => 'ref']]]);
        $this->sync($manifest);

        $plan = $this->sync($manifest);

        self::assertTrue($plan->isEmpty());
        self::assertCount(0, $plan);
    }

    public function testRoundTrip(): void
    {
        $manifest = self::manifest('A', ['A' => ['title' => 'A'], 'B' => ['n' => 1], 'C' => []], [['A', 'B', ['field' => 'ref']], ['B', 'C']]);
        $this->sync($manifest);

        $read = Sync\Snapshot::read($this->store, $manifest)->manifest();

        self::assertEquals($manifest->nodes()->toArray(), $read->nodes()->toArray());
        self::assertEqualsCanonicalizing(Tests\Fixture\Edges::values($manifest->edges()), Tests\Fixture\Edges::values($read->edges()));
    }

    public function testUpdate(): void
    {
        $this->sync(self::manifest('A', ['A' => ['title' => 'A']]));

        $plan = $this->sync(self::manifest('A', ['A' => ['title' => 'A2', 'n' => 1]]));

        self::assertCount(1, $plan);
        $op = $plan->nodes(Sync\ChangeType::Update)[0];
        self::assertSame(['title' => 'A', 'origins' => ['A']], $op->before?->toArray());
        self::assertSame(['title' => 'A2', 'n' => 1, 'origins' => ['A']], $op->props->toArray());
        self::assertSame([], $op->removes);
        self::assertEquals(['A' => ['title' => 'A2', 'n' => 1, 'origins' => ['A']]], $this->nodes());
    }

    public function testUpdateRemovesProps(): void
    {
        $this->sync(self::manifest('A', ['A' => ['title' => 'A', 'n' => 1], 'B' => []], [['A', 'B', ['field' => 'ref', 'w' => 2]], ['B', 'A']]));

        $plan = $this->sync(self::manifest('A', ['A' => ['title' => 'A'], 'B' => []], [['A', 'B', ['field' => 'ref']], ['B', 'A']]));

        self::assertSame(['n'], $plan->nodes(Sync\ChangeType::Update)[0]->removes);
        self::assertSame(['w'], $plan->edges(Sync\ChangeType::Update)[0]->removes);
        self::assertEquals(['A' => ['title' => 'A', 'origins' => ['A']], 'B' => ['origins' => ['A']]], $this->nodes());
        self::assertEqualsCanonicalizing([
            ['A', 'B', ['field' => 'ref', 'origins' => ['A']]],
            ['B', 'A', ['origins' => ['A']]],
        ], $this->edges(), 'The rewritten node keeps its edges in both directions');
    }

    public function testLeave(): void
    {
        $this->sync(self::manifest('A', ['A' => [], 'B' => []], [['A', 'B'], ['B', 'A']]));

        $plan = $this->sync(self::manifest('A', ['A' => []]));

        self::assertSame(['B'], array_map(static fn (Sync\NodeChange $op): string => $op->id->value, $plan->nodes(Sync\ChangeType::Delete)));
        self::assertSame([], $plan->nodes(Sync\ChangeType::Delete)[0]->props->toArray());
        self::assertCount(2, $plan->edges(Sync\ChangeType::Delete));
        self::assertEquals(['A' => ['origins' => ['A']]], $this->nodes());
        self::assertSame([], $this->edges());
    }

    public function testSharedNode(): void
    {
        $this->sync(self::manifest('A', ['A' => [], 'V' => ['url' => 'v']], [['A', 'V']]));
        $this->sync(self::manifest('C', ['C' => [], 'V' => ['title' => 'V']], [['C', 'V']]));
        self::assertEquals(['url' => 'v', 'title' => 'V', 'origins' => ['A', 'C']], $this->nodes()['V'], 'Props from another origin are merged');

        $plan = $this->sync(self::manifest('A', ['A' => []]));

        self::assertSame([], $plan->nodes(Sync\ChangeType::Delete), 'A node of another origin is never deleted');
        $op = $plan->nodes(Sync\ChangeType::Update)[0];
        self::assertSame('V', $op->id->value);
        self::assertEquals(['url' => 'v', 'title' => 'V', 'origins' => ['C']], $op->props->toArray());
        self::assertEquals(['url' => 'v', 'title' => 'V', 'origins' => ['C']], $this->nodes()['V']);
        self::assertSame([['C', 'V', ['origins' => ['C']]]], $this->edges());
    }

    public function testUnownedNode(): void
    {
        $this->store->upsertNode(Id\NodeId::of('X'), Props\NodeProps::of(['kept' => true]));

        $plan = $this->sync(self::manifest('A', ['A' => [], 'X' => ['title' => 'X']]));

        $op = $plan->nodes(Sync\ChangeType::Update)[0];
        self::assertSame('X', $op->id->value);
        self::assertSame([], $op->removes, 'A node without origins only gains props');
        self::assertEquals(['kept' => true, 'title' => 'X', 'origins' => ['A']], $this->nodes()['X']);
    }

    public function testOtherNodesUntouched(): void
    {
        $manifest = self::manifest('A', ['A' => []]);
        $this->sync($manifest);
        $this->store->upsertNode(Id\NodeId::of('Y'), Props\NodeProps::of(['n' => 1]));
        $this->store->connect(Id\NodeId::of('A'), Id\NodeId::of('Y'), Props\EdgeProps::of());
        $this->store->connect(Id\NodeId::of('Y'), Id\NodeId::of('A'), Props\EdgeProps::of(['origins' => ['Z']]));

        self::assertTrue($this->sync($manifest)->isEmpty(), 'Nodes and edges without the origin are left alone');
        self::assertEquals(['n' => 1], $this->nodes()['Y']);
        self::assertEqualsCanonicalizing([['A', 'Y', []], ['Y', 'A', ['origins' => ['Z']]]], $this->edges());
    }

    public function testPropsMerge(): void
    {
        $firstWins = new class implements Sync\PropsMergeInterface {
            public function node(Props\NodePropsInterface $props, Props\NodePropsInterface $more): Props\NodePropsInterface
            {
                return $more->with($props);
            }

            public function edge(Props\EdgePropsInterface $props, Props\EdgePropsInterface $more): Props\EdgePropsInterface
            {
                return $more->with($props);
            }
        };
        $this->sync(self::manifest('A', ['V' => ['title' => 'A']]));

        $this->sync(self::manifest('C', ['V' => ['title' => 'C']]), $firstWins);

        self::assertEquals(['title' => 'A', 'origins' => ['A', 'C']], $this->nodes()['V']);
    }

    public function testSkipped(): void
    {
        $this->store->upsertNode(Id\NodeId::of('EXISTS'), Props\NodeProps::of());

        $plan = $this->sync(self::manifest('A', ['A' => []], [['A', 'GONE', ['field' => 'ref']], ['A', 'EXISTS']]));

        self::assertSame([['A', 'GONE', ['field' => 'ref']]], Tests\Fixture\Edges::values($plan->skipped()));
        self::assertSame([['A', 'EXISTS', ['origins' => ['A']]]], $this->edges(), 'An edge to a node already in the graph is written');
    }

    public function testSkippedDeletedNode(): void
    {
        $this->sync(self::manifest('A', ['A' => [], 'B' => []], [['A', 'B']]));

        $plan = $this->sync(self::manifest('A', ['A' => []], [['A', 'B']]));

        self::assertSame('B', $plan->nodes(Sync\ChangeType::Delete)[0]->id->value);
        self::assertSame([['A', 'B', []]], Tests\Fixture\Edges::values($plan->skipped()), 'An edge to a node the plan deletes is skipped');
        self::assertSame([], $this->edges());
    }

    public function testOriginMismatch(): void
    {
        $snapshot = Sync\Snapshot::read($this->store, self::manifest('A', ['A' => []]));

        $this->expectException(\InvalidArgumentException::class);
        Sync\Plan::between($snapshot, self::manifest('B', ['B' => []]));
    }

    public function testApplyOrder(): void
    {
        $this->sync(self::manifest('A', ['A' => [], 'B' => []], [['A', 'B']]));
        $manifest = self::manifest('A', ['A' => [], 'C' => []], [['A', 'C']]);
        $plan = Sync\Plan::between(Sync\Snapshot::read($this->store, $manifest), $manifest);
        $adapter = new Tests\Double\RecordingAdapter();

        $plan->apply(new AdapterGraphStore($adapter));

        self::assertSame([
            ['disconnect', ['from' => 'A', 'to' => 'B']],
            ['deleteNode', ['id' => 'B']],
            ['upsertNode', ['id' => 'C', 'props' => ['origins' => ['A']]]],
            ['connect', ['from' => 'A', 'to' => 'C', 'props' => ['origins' => ['A']]]],
        ], $adapter->calls);
    }

    /**
     * Plans and applies the manifest.
     */
    private function sync(Sync\Manifest $manifest, Sync\PropsMergeInterface $merge = new Sync\LastWins()): Sync\Plan
    {
        $plan = Sync\Plan::between(Sync\Snapshot::read($this->store, $manifest), $manifest, $merge);
        $plan->apply($this->store);

        return $plan;
    }

    /**
     * @return array<string, array<string,mixed>>
     */
    private function nodes(): array
    {
        return Node\Nodes::of($this->store->nodes())->toArray();
    }

    /**
     * @return list<array{0: string, 1: string, 2: array<string,mixed>}>
     */
    private function edges(): array
    {
        return Tests\Fixture\Edges::values($this->store->edges());
    }

    /**
     * @param array<string, array<string,mixed>> $nodes
     *   props by node id
     * @param list<array{0: string, 1: string, 2?: array<string,mixed>}> $edges
     *   [from, to, props]
     */
    private static function manifest(string $origin, array $nodes, array $edges = []): Sync\Manifest
    {
        $manifest = new Sync\Manifest(Id\NodeId::of($origin));
        foreach ($nodes as $id => $props) {
            $manifest->addNode(new Node\Node(Id\NodeId::of($id)), Props\NodeProps::of($props));
        }
        foreach ($edges as $edge) {
            $manifest->addEdge(Id\NodeId::of($edge[0]), Id\NodeId::of($edge[1]), Props\EdgeProps::of($edge[2] ?? []));
        }

        return $manifest;
    }
}
