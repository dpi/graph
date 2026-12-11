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
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(Sync\Manifests::class)]
#[CoversTrait(Sync\FromManifests::class)]
final class ManifestsTest extends TestCase
{
    public function testManifests(): void
    {
        $combined = new Sync\Manifests([$this->article('A', 'T'), $this->article('T', 'A')]);

        self::assertSame([
            'A' => ['label' => 'A', 'origins' => ['A']],
            'url:A' => ['url' => '/A', 'origins' => ['A']],
            'T' => ['label' => 'T', 'origins' => ['T']],
            'url:T' => ['url' => '/T', 'origins' => ['T']],
        ], Node\Nodes::of($combined->nodes())->toArray());
        self::assertEqualsCanonicalizing([
            ['url:A', 'A', ['field' => 'canonical', 'origins' => ['A']]],
            ['A', 'T', ['field' => 'ref', 'origins' => ['A']]],
            ['url:T', 'T', ['field' => 'canonical', 'origins' => ['T']]],
            ['T', 'A', ['field' => 'ref', 'origins' => ['T']]],
        ], Tests\Fixture\Edges::values($combined->edges()));
    }

    public function testOrphanEdge(): void
    {
        $combined = new Sync\Manifests([$this->article('A', 'gone')]);

        self::assertSame([['url:A', 'A', ['field' => 'canonical', 'origins' => ['A']]]], Tests\Fixture\Edges::values($combined->edges()));
        self::assertSame(2, $combined->edgeCount(), 'At most');
    }

    public function testSharedNode(): void
    {
        $video = static function (string $origin, array $props): Sync\Manifest {
            $manifest = new Sync\Manifest(Id\NodeId::of($origin));
            $manifest->addNode(new Node\Node(Id\NodeId::of($origin)), Props\NodeProps::of());
            $manifest->addNode(new Node\Node(Id\NodeId::of('video')), Props\NodeProps::of($props));
            $manifest->addEdge(Id\NodeId::of($origin), Id\NodeId::of('video'), Props\EdgeProps::of(['field' => 'body']));

            return $manifest;
        };
        $combined = new Sync\Manifests([$video('A', ['url' => 'v']), $video('B', ['url' => 'v', 'title' => 'V'])]);

        $yielded = [];
        foreach ($combined->nodes() as $node => $props) {
            $yielded[] = [$node->id()->value, $props->toArray()];
        }

        self::assertSame([
            ['A', ['origins' => ['A']]],
            ['video', ['url' => 'v', 'origins' => ['A']]],
            ['B', ['origins' => ['B']]],
            ['video', ['url' => 'v', 'title' => 'V', 'origins' => ['A', 'B']]],
        ], $yielded);
        self::assertSame(['A', 'B'], $combined->originsOf(Id\NodeId::of('video')));
    }

    public function testSharedOrigin(): void
    {
        $menu = static function (): Sync\Manifest {
            $manifest = new Sync\Manifest(Id\NodeId::of('menu'));
            $manifest->addNode(new Node\Node(Id\NodeId::of('menu')), Props\NodeProps::of(['label' => 'Main']));

            return $manifest;
        };

        $ids = [];
        foreach ((new Sync\Manifests([$menu(), $menu()]))->nodes() as $node => $_) {
            $ids[] = $node->id()->value;
        }
        self::assertSame(['menu'], $ids, 'Yielded once: the second changes nothing');
    }

    public function testEdgeMerge(): void
    {
        $edge = static function (string $origin, string $field): Sync\Manifest {
            $manifest = new Sync\Manifest(Id\NodeId::of($origin));
            $manifest->addNode(new Node\Node(Id\NodeId::of('old')), Props\NodeProps::of());
            $manifest->addNode(new Node\Node(Id\NodeId::of('new')), Props\NodeProps::of());
            $manifest->addEdge(Id\NodeId::of('old'), Id\NodeId::of('new'), Props\EdgeProps::of(['field' => $field]));

            return $manifest;
        };
        $joinFields = new class implements Sync\PropsMergeInterface {
            public function node(Props\NodePropsInterface $props, Props\NodePropsInterface $more): Props\NodePropsInterface
            {
                return $props->with($more);
            }

            public function edge(Props\EdgePropsInterface $props, Props\EdgePropsInterface $more): Props\EdgePropsInterface
            {
                return Props\EdgeProps::of(['field' => implode(',', array_filter([$props['field'], $more['field']], is_string(...)))]);
            }
        };

        $combined = new Sync\Manifests([$edge('alias', 'alias'), $edge('redirect', 'redirect')], $joinFields);

        self::assertSame([['old', 'new', ['field' => 'alias,redirect', 'origins' => ['alias', 'redirect']]]], Tests\Fixture\Edges::values($combined->edges()));
    }

    public function testSingleRead(): void
    {
        $combined = new Sync\Manifests([]);

        $this->expectException(\LogicException::class);
        foreach ([1, 2] as $_) {
            iterator_to_array($combined->nodes());
        }
    }

    /**
     * Reading every edge releases the origins and edges, but keeps has() and
     * edgeCount().
     */
    public function testRelease(): void
    {
        $combined = new Sync\Manifests([$this->article('A', 'T'), $this->article('T', 'A')]);
        self::assertFalse($combined->released());

        self::assertCount(4, iterator_to_array($combined->edges(), false));
        self::assertTrue($combined->released());
        self::assertTrue($combined->has(Id\NodeId::of('url:A')));
        self::assertSame(4, $combined->edgeCount());

        $this->expectException(\LogicException::class);
        iterator_to_array($combined->edges(), false);
    }

    /**
     * The origins of a node are unknown once every edge is read.
     */
    public function testReleasedOrigins(): void
    {
        $combined = new Sync\Manifests([$this->article('A', 'T')]);
        iterator_to_array($combined->edges(), false);

        $this->expectException(\LogicException::class);
        $combined->originsOf(Id\NodeId::of('A'));
    }

    /**
     * Rebuilds the edges of node ids with a property, and of numeric values.
     */
    public function testIdKeys(): void
    {
        $manifest = new Sync\Manifest(Id\NodeId::of('1'));
        $manifest->addNode(new Node\Node(Id\NodeId::of('1')), Props\NodeProps::of());
        $manifest->addNode(new Node\Node(Id\NodeId::of('1', 'uuid')), Props\NodeProps::of());
        $manifest->addEdge(Id\NodeId::of('1'), Id\NodeId::of('1', 'uuid'), Props\EdgeProps::of());
        $manifest->addEdge(Id\NodeId::of('1', 'uuid'), Id\NodeId::of('1'), Props\EdgeProps::of());

        $edges = [];
        foreach ((new Sync\Manifests([$manifest]))->edges() as $edge => $_) {
            $edges[] = [(string) $edge->from->id(), (string) $edge->to->id()];
        }

        self::assertSame([['1', 'uuid:1'], ['uuid:1', '1']], $edges);
    }

    /**
     * Loading the source gives the same graph as applying the plan of each
     * manifest, one after another.
     */
    public function testLoad(): void
    {
        $manifests = [$this->article('A', 'T'), $this->article('T', 'A'), $this->article('B', 'A')];
        $source = new class($manifests) implements Sync\ManifestSourceInterface {
            use Sync\FromManifests;

            /**
             * @param list<Sync\Manifest> $list
             */
            public function __construct(
                private readonly array $list,
            ) {
            }

            public function manifests(): iterable
            {
                return $this->list;
            }

            public function nodeCount(): int
            {
                return count($this->list);
            }
        };

        $loaded = self::graph();
        Source\GraphSourceLoader::load($source, $loaded);
        $planned = self::graph();
        // twice: the second time, no edge is skipped
        foreach ([...$manifests, ...$manifests] as $manifest) {
            Sync\Plan::between(Sync\Snapshot::read($planned, $manifest), $manifest)->apply($planned);
        }

        self::assertEquals(Node\Nodes::of($loaded->nodes())->toArray(), Node\Nodes::of($planned->nodes())->toArray());
        self::assertEqualsCanonicalizing(iterator_to_array($loaded->edges(), false), iterator_to_array($planned->edges(), false));
        self::assertTrue($source->has(Id\NodeId::of('url:B')));
        // A second read of the edges reads the manifests again: the canonical
        // URL edge of each article, and the references A -> T, T -> A, B -> A.
        self::assertCount(6, iterator_to_array($source->edges(), false));
    }

    /**
     * An article node, the article URL that leads to the node, and a reference
     * to another article.
     */
    private function article(string $id, string $to): Sync\Manifest
    {
        $manifest = new Sync\Manifest(Id\NodeId::of($id));
        $manifest->addNode(new Node\Node(Id\NodeId::of($id)), Props\NodeProps::of(['label' => $id]));
        $manifest->addNode(new Node\Node(Id\NodeId::of('url:' . $id)), Props\NodeProps::of(['url' => '/' . $id]));
        $manifest->addEdge(Id\NodeId::of('url:' . $id), Id\NodeId::of($id), Props\EdgeProps::of(['field' => 'canonical']));
        $manifest->addEdge(Id\NodeId::of($id), Id\NodeId::of($to), Props\EdgeProps::of(['field' => 'ref']));

        return $manifest;
    }

    private static function graph(): AdapterGraphStore
    {
        $graph = new AdapterGraphStore(new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])));
        $graph->ensureSchema();

        return $graph;
    }
}
