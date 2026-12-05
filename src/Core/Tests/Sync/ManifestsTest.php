<?php

declare(strict_types=1);

namespace Dpi\Graph\Tests\Sync;

use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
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
            $manifest->addNode(new Node\Node(Id\NodeId::of($origin)));
            $manifest->addNode(new Node\Node(Id\NodeId::of('video')), $props);
            $manifest->addEdge(Id\NodeId::of($origin), Id\NodeId::of('video'), ['field' => 'body']);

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
            $manifest->addNode(new Node\Node(Id\NodeId::of('menu')), ['label' => 'Main']);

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
            $manifest->addNode(new Node\Node(Id\NodeId::of('old')));
            $manifest->addNode(new Node\Node(Id\NodeId::of('new')));
            $manifest->addEdge(Id\NodeId::of('old'), Id\NodeId::of('new'), ['field' => $field]);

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
     * An article node, the article URL that leads to the node, and a reference
     * to another article.
     */
    private function article(string $id, string $to): Sync\Manifest
    {
        $manifest = new Sync\Manifest(Id\NodeId::of($id));
        $manifest->addNode(new Node\Node(Id\NodeId::of($id)), ['label' => $id]);
        $manifest->addNode(new Node\Node(Id\NodeId::of('url:' . $id)), ['url' => '/' . $id]);
        $manifest->addEdge(Id\NodeId::of('url:' . $id), Id\NodeId::of($id), ['field' => 'canonical']);
        $manifest->addEdge(Id\NodeId::of($id), Id\NodeId::of($to), ['field' => 'ref']);

        return $manifest;
    }
}
