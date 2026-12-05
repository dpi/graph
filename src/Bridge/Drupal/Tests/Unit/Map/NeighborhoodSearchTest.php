<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Map;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A page with nested paragraphs, an image, a file, and two more pages.
 *
 * The page contains an accordion paragraph, which contains an item paragraph,
 * which contains an image. The image has a file. An article also uses the
 * image. A paragraph contains nothing. Another page references the article.
 */
#[CoversClass(Bridge\Map\NeighborhoodSearch::class)]
#[CoversClass(Bridge\Map\Neighborhood::class)]
final class NeighborhoodSearchTest extends TestCase
{
    private AdapterGraphStore $graph;

    /**
     * The nodes the user cannot view, by id.
     *
     * @var list<string>
     */
    private array $hidden = [];

    protected function setUp(): void
    {
        $adapter = new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $adapter->setNodeFactory(new Bridge\Node\DrupalNodeFactory());
        $this->graph = new AdapterGraphStore($adapter);
        $this->graph->ensureSchema();
        $this->graph->import(
            Node\Nodes::fromArray([
                'page' => ['type' => 'node'],
                'accordion' => ['type' => 'paragraph'],
                'item' => ['type' => 'paragraph'],
                'image' => ['type' => 'media'],
                'file' => ['type' => 'file'],
                'article' => ['type' => 'node'],
                'empty' => ['type' => 'paragraph'],
                'other' => ['type' => 'node'],
            ]),
            self::edges([
                ['page', 'accordion', ['relation' => 'reference', 'field' => 'field_content']],
                ['accordion', 'item'],
                ['item', 'image'],
                ['image', 'file'],
                ['article', 'image', ['relation' => 'reference', 'field' => 'field_hero']],
                ['page', 'empty'],
                ['other', 'article'],
            ]),
        );
    }

    /**
     * Each hop is an edge.
     */
    public function testHop(): void
    {
        $uses = $this->around('page', 3, Traversal\Direction::Out);

        self::assertEqualsCanonicalizing(['page' => 0, 'accordion' => 1, 'empty' => 1, 'item' => 2, 'image' => 3], self::hops($uses));
        self::assertEqualsCanonicalizing(['page>accordion', 'page>empty', 'accordion>item', 'item>image'], self::edgeIds($uses));
        self::assertSame(['relation' => 'reference', 'field' => 'field_content'], $uses->edges[self::edge('page', 'accordion')]->toArray());
        self::assertFalse($uses->truncated);
    }

    /**
     * Every direction from every node reached.
     */
    public function testEveryDirection(): void
    {
        // Out to the image, then into the image from the item, and out to the
        // file. Into the article from the other page.
        $both = $this->around('article', 2, Traversal\Direction::Out, Traversal\Direction::In);
        self::assertEqualsCanonicalizing(['article' => 0, 'image' => 1, 'other' => 1, 'item' => 2, 'file' => 2], self::hops($both));

        self::assertSame(['article' => 0, 'other' => 1], self::hops($this->around('article', 2, Traversal\Direction::In)));
        self::assertSame(['article' => 0], self::hops($this->around('article', 2)));
    }

    /**
     * The edges between nodes of the last hop.
     */
    public function testLastHopEdges(): void
    {
        // The image and the other page are both one hop from the article, so
        // the edge between them is on the map.
        $this->graph->connect(Id\NodeId::of('other'), Id\NodeId::of('image'), Props\EdgeProps::of());
        self::assertContains('other>image', self::edgeIds($this->around('article', 1, Traversal\Direction::Out, Traversal\Direction::In)));

        // Into the image alone, the accordion is the last hop and the article
        // is the hop before. The search into the image does not follow the edge
        // out of the article, but the edge is still on the map.
        $this->graph->connect(Id\NodeId::of('article'), Id\NodeId::of('accordion'), Props\EdgeProps::of());
        $usedBy = $this->around('image', 2, Traversal\Direction::In);
        self::assertSame(2, $usedBy->hops(Id\NodeId::of('accordion')));
        self::assertContains('article>accordion', self::edgeIds($usedBy));
    }

    /**
     * A carrier is shown when the carrier leads on.
     */
    public function testCarrierLeadsOn(): void
    {
        $search = $this->search(uses: ['paragraph']);

        // The accordion leads on, through the item, to the image, beyond the
        // hop. The empty paragraph leads nowhere.
        $uses = $search->around($this->subject('page'), 1, Traversal\Direction::Out);
        self::assertSame(['page' => 0, 'accordion' => 1], self::hops($uses));
        self::assertSame(['page>accordion'], self::edgeIds($uses));

        // The same search again, from what the search kept.
        self::assertSame(['page' => 0, 'accordion' => 1, 'item' => 2, 'image' => 3], self::hops($search->around($this->subject('page'), 3, Traversal\Direction::Out)));
    }

    /**
     * A carrier leads only in the direction reached.
     */
    public function testCarrierDirection(): void
    {
        // Into the image, the item is a Used by carrier, which leads on to the
        // page through the accordion.
        self::assertEqualsCanonicalizing(['image' => 0, 'article' => 1, 'item' => 1], self::hops($this->search(usedBy: ['paragraph'])->around($this->subject('image'), 1, Traversal\Direction::In)));
        // The Uses carriers are not Used by carriers.
        self::assertEqualsCanonicalizing(['image' => 0, 'article' => 1, 'item' => 1], self::hops($this->search(uses: ['media', 'paragraph'])->around($this->subject('image'), 1, Traversal\Direction::In)));

        // Into the image, a carrier contained only in carriers leads nowhere.
        // Nothing is reached through the carrier, so the accordion is not
        // reached.
        $this->graph->deleteNode(Id\NodeId::of('page'));
        self::assertEqualsCanonicalizing(['image' => 0, 'article' => 1, 'other' => 2], self::hops($this->search(usedBy: ['paragraph'])->around($this->subject('image'), 3, Traversal\Direction::In)));
    }

    /**
     * What the user cannot view is skipped.
     */
    public function testNotViewable(): void
    {
        $this->hidden = ['image'];
        $both = $this->around('article', 2, Traversal\Direction::Out, Traversal\Direction::In);
        self::assertSame(['article' => 0, 'other' => 1], self::hops($both));
        self::assertSame(['other>article'], self::edgeIds($both));

        // A carrier does not lead on through what the user cannot view.
        self::assertSame(['page' => 0], self::hops($this->search(uses: ['paragraph'])->around($this->subject('page'), 3, Traversal\Direction::Out)));
    }

    /**
     * The search stops at the maximum number of nodes.
     */
    public function testMostNodes(): void
    {
        $search = $this->search(uses: ['paragraph'], maxNodes: 2);

        // The skipped empty paragraph does not count.
        $uses = $search->around($this->subject('page'), 3, Traversal\Direction::Out);
        self::assertSame(['page' => 0, 'accordion' => 1], self::hops($uses));
        self::assertTrue($uses->truncated);

        self::assertFalse($this->search(maxNodes: 3)->around($this->subject('page'), 1, Traversal\Direction::Out)->truncated);
    }

    /**
     * @param list<string> $uses
     *   the types of the Uses carriers
     * @param list<string> $usedBy
     *   the types of the Used by carriers
     */
    private function search(array $uses = [], array $usedBy = [], int $maxNodes = \PHP_INT_MAX): Bridge\Map\NeighborhoodSearch
    {
        $hidden = $this->hidden;
        $visibility = new class($hidden) implements Bridge\Map\NodeVisibility {
            /**
             * @param list<string> $hidden
             */
            public function __construct(
                private readonly array $hidden,
            ) {
            }

            public function preloadNodes(Node\Nodes $nodes): void
            {
            }

            public function viewable(Node\NodeInterface $node): bool
            {
                return !in_array($node->id()->value, $this->hidden, true);
            }
        };

        return new Bridge\Map\NeighborhoodSearch($this->graph, $visibility, self::types(...$uses), self::types(...$usedBy), $maxNodes);
    }

    private function around(string $id, int $hops, Traversal\Direction ...$directions): Bridge\Map\Neighborhood
    {
        return $this->search()->around($this->subject($id), $hops, ...$directions);
    }

    private function subject(string $id): Node\NodeWithProps
    {
        return $this->graph->loadNode(Id\NodeId::of($id)) ?? throw new \LogicException("No node {$id}");
    }

    /**
     * @return list<Filter\Selector>
     */
    private static function types(string ...$types): array
    {
        return array_map(static fn (string $type): Filter\Selector => Filter\Selector::ofProps(['type' => $type]), array_values($types));
    }

    /**
     * @return array<string, int>
     */
    private static function hops(Bridge\Map\Neighborhood $neighborhood): array
    {
        $hops = [];
        foreach ($neighborhood->nodes as $node => $props) {
            $hops[$node->id()->value] = $neighborhood->hops($node);
        }

        return $hops;
    }

    /**
     * @return list<string>
     */
    private static function edgeIds(Bridge\Map\Neighborhood $neighborhood): array
    {
        return array_map(static fn (Edge\Edge $edge): string => $edge->from->id()->value . '>' . $edge->to->id()->value, $neighborhood->edges->ids());
    }

    private static function edge(string $from, string $to): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node(Id\NodeId::of($from)), new Node\Node(Id\NodeId::of($to)));
    }

    /**
     * @param list<array{0: string, 1: string, 2?: array<string, mixed>}> $edges
     *   [from, to, props]
     */
    private static function edges(array $edges): Edge\Edges
    {
        $map = new Edge\Edges();
        foreach ($edges as $edge) {
            $map[self::edge($edge[0], $edge[1])] = Props\EdgeProps::of($edge[2] ?? []);
        }

        return $map;
    }
}
