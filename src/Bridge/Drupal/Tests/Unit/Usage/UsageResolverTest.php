<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Usage;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Profile;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An image used by pages and articles, directly and through paragraphs.
 *
 * A page uses the image through nested paragraphs, and an article uses the
 * image directly. Another page uses the image through a page. An article only
 * references that article. An article uses a page.
 */
#[CoversClass(Bridge\Usage\UsageResolver::class)]
#[CoversClass(Bridge\Usage\Usage::class)]
#[CoversClass(Bridge\Usage\UsageResult::class)]
final class UsageResolverTest extends TestCase
{
    private Bridge\Usage\UsageResolver $usage;

    protected function setUp(): void
    {
        $graph = self::graph();
        $node = self::entity(...);
        $graph->import(
            Node\Nodes::fromArray([
                'drupal:entity:media:1' => $node('media', 'image', 1),
                'drupal:entity:paragraph:10' => $node('paragraph', 'accordion_item', 10),
                'drupal:entity:paragraph:11' => $node('paragraph', 'accordion', 11),
                'drupal:entity:node:1' => $node('node', 'page', 1),
                'drupal:entity:node:2' => $node('node', 'article', 2),
                'drupal:entity:node:3' => $node('node', 'article', 3),
                'drupal:entity:node:4' => $node('node', 'page', 4),
                'drupal:entity:paragraph:12' => $node('paragraph', 'text', 12),
                'drupal:entity:node:5' => $node('node', 'article', 5),
            ]),
            self::edges([
                ['drupal:entity:paragraph:10', 'drupal:entity:media:1'],
                ['drupal:entity:paragraph:11', 'drupal:entity:paragraph:10'],
                ['drupal:entity:node:1', 'drupal:entity:paragraph:11'],
                ['drupal:entity:node:2', 'drupal:entity:media:1', ['relation' => 'reference', 'field' => 'field_hero']],
                // an article that only references an article that uses the
                // image
                ['drupal:entity:node:3', 'drupal:entity:node:2'],
                ['drupal:entity:node:4', 'drupal:entity:paragraph:12'],
                // a page that embeds the page that uses the image
                ['drupal:entity:paragraph:12', 'drupal:entity:node:1'],
                // an article that references that page
                ['drupal:entity:node:5', 'drupal:entity:node:4'],
            ]),
        );
        $this->usage = new Bridge\Usage\UsageResolver($graph);
    }

    /**
     * The search stops at anchors.
     */
    public function testStopsAtAnchors(): void
    {
        $usages = $this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'))->usages;

        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:node:1' => 3], self::hops($usages));
        self::assertSame(Id\NodeId::list(['drupal:entity:paragraph:11', 'drupal:entity:paragraph:10']), $usages[1]->trail->ids());
        self::assertSame([], $usages[0]->trail->ids());
        self::assertSame([self::edge('drupal:entity:node:1', 'drupal:entity:paragraph:11'), self::edge('drupal:entity:paragraph:11', 'drupal:entity:paragraph:10'), self::edge('drupal:entity:paragraph:10', 'drupal:entity:media:1')], $usages[1]->edges->ids());
        self::assertSame('field_hero', $usages[0]->edges[self::edge('drupal:entity:node:2', 'drupal:entity:media:1')]['field']);
        self::assertSame('page', Bridge\Props\DrupalNodeProps::of($usages[1]->end->props)->bundle);
    }

    /**
     * A result has the store connection.
     */
    public function testStoreConnection(): void
    {
        self::assertNull($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'))->connection);

        $graph = self::graph();
        $usage = new Bridge\Usage\UsageResolver(new AdapterGraphStore($graph->adapter, 'main'));
        self::assertSame('main', $usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'))->connection);
        self::assertSame('main', $usage->uses(Id\NodeId::of('drupal:entity:node:4'), self::types('node'), self::types('paragraph'))->connection);
    }

    /**
     * An entity uses what the entity contains, up to anchors.
     */
    public function testUsesUpToAnchors(): void
    {
        $uses = $this->usage->uses(Id\NodeId::of('drupal:entity:node:4'), self::types('node'), self::types('paragraph'))->usages;

        // the page that the paragraph embeds, but not the image of that page,
        // since the page is an anchor
        self::assertSame(['drupal:entity:node:1' => 2], self::hops($uses));
        self::assertSame(Id\NodeId::list(['drupal:entity:paragraph:12']), $uses[0]->trail->ids());
    }

    /**
     * Trails run from the user.
     */
    public function testTrails(): void
    {
        $uses = $this->usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), self::types('paragraph'))->usages;

        self::assertSame(['drupal:entity:media:1' => 3], self::hops($uses));
        self::assertSame(Id\NodeId::list(['drupal:entity:paragraph:11', 'drupal:entity:paragraph:10']), $uses[0]->trail->ids());
        self::assertSame([self::edge('drupal:entity:node:1', 'drupal:entity:paragraph:11'), self::edge('drupal:entity:paragraph:11', 'drupal:entity:paragraph:10'), self::edge('drupal:entity:paragraph:10', 'drupal:entity:media:1')], $uses[0]->edges->ids());
    }

    /**
     * Direct reach passes through carriers, then one reference.
     */
    public function testDirectReach(): void
    {
        // without anchors, Full follows the embedded page to the image of that
        // page
        self::assertSame(['drupal:entity:node:1' => 2, 'drupal:entity:media:1' => 5], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:4'), [], self::types('paragraph'))->usages));
        // Direct stops at the page, the first node past the page paragraphs
        $uses = $this->usage->uses(Id\NodeId::of('drupal:entity:node:4'), [], self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages;
        self::assertSame(['drupal:entity:node:1' => 2], self::hops($uses));
        self::assertSame(Id\NodeId::list(['drupal:entity:paragraph:12']), $uses[0]->trail->ids());
        // however deep the paragraphs are
        self::assertSame(['drupal:entity:media:1' => 3], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:1'), [], self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages));
        // and with no carrier, only what the entity references itself
        self::assertSame(['drupal:entity:node:4' => 1], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:5'), [], self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages));
    }

    /**
     * A count is the number of usages that the search lists, with each reach,
     * and with or without anchors.
     */
    public function testCounts(): void
    {
        $carriers = self::types('paragraph');
        foreach (['drupal:entity:media:1', 'drupal:entity:node:1', 'drupal:entity:node:4', 'drupal:entity:node:5'] as $id) {
            $id = Id\NodeId::of($id);
            foreach (Bridge\Usage\Reach::cases() as $reach) {
                foreach ([[], self::types('node')] as $anchors) {
                    self::assertSame(
                        count($this->usage->usedBy($id, $anchors, $carriers, reach: $reach)),
                        $this->usage->countUsedBy($id, $anchors, $carriers, reach: $reach),
                    );
                    self::assertSame(
                        count($this->usage->uses($id, $anchors, $carriers, reach: $reach)),
                        $this->usage->countUses($id, $anchors, $carriers, reach: $reach),
                    );
                }
            }
        }
        // the reach makes a difference: the embedded page, and past the page,
        // the image of that page
        self::assertSame(1, $this->usage->countUses(Id\NodeId::of('drupal:entity:node:4'), [], $carriers, reach: Bridge\Usage\Reach::Direct));
        self::assertSame(2, $this->usage->countUses(Id\NodeId::of('drupal:entity:node:4'), [], $carriers, reach: Bridge\Usage\Reach::Full));
    }

    /**
     * Direct reach passes through whatever the carriers select.
     */
    public function testDirectReachCarrierSelect(): void
    {
        // the embedded nodes, of every type: the sections and the section
        // inline blocks
        $embedded = [Filter\Selector::ofProps(['kind' => Bridge\Node\EntityKind::Embedded->value])];
        self::assertSame(['drupal:entity:media:1' => 3, 'drupal:entity:node:2' => 3], self::hops(self::layout()->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), $embedded, reach: Bridge\Usage\Reach::Direct)->usages));
        // pages too, though not embedded: past the page that an article
        // references, and the page that page embeds, to the image
        $pages = [Filter\Selector::ofProps(['type' => 'node', 'bundle' => 'page']), ...$embedded];
        self::assertSame(['drupal:entity:media:1' => 6], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:5'), [], $pages, reach: Bridge\Usage\Reach::Direct)->usages));
    }

    /**
     * Direct reach back passes through carriers, then one reference.
     */
    public function testDirectReachBack(): void
    {
        // the page whose paragraphs contain the image, and the article that
        // contains the image. Not the nodes that reference those two.
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:node:1' => 3], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [], self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages));
        // where Full reach, without anchors, goes on to everything that
        // references those two in turn
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:node:3' => 2, 'drupal:entity:node:1' => 3, 'drupal:entity:node:4' => 5, 'drupal:entity:node:5' => 6], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [], self::types('paragraph'))->usages));
        // a page embedded in the paragraph of another page: the page that
        // contains the paragraph
        self::assertSame(['drupal:entity:node:4' => 2], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages));
        // a carrier passed through is in the trail, from the user towards the
        // entity
        $usages = $this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'), self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages;
        self::assertSame(Id\NodeId::list(['drupal:entity:paragraph:11', 'drupal:entity:paragraph:10']), $usages[1]->trail->ids());
        // with no carrier, what references the entity itself, embedded or not
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:paragraph:10' => 1], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'), [], reach: Bridge\Usage\Reach::Direct)->usages));
    }

    /**
     * Direct reach stops at an embedded anchor.
     */
    public function testDirectReachEmbeddedAnchor(): void
    {
        // paragraphs as anchors: the first paragraph stops the search, and is
        // listed
        self::assertSame(['drupal:entity:paragraph:11' => 1], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('paragraph'), [], reach: Bridge\Usage\Reach::Direct)->usages));
        // as anchors and carriers too: still an anchor, so the result is the
        // same
        self::assertSame(['drupal:entity:paragraph:11' => 1], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('paragraph'), self::types('paragraph'), reach: Bridge\Usage\Reach::Direct)->usages));
        // and back: the paragraph that contains the image, not the page past
        // the paragraph
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:paragraph:10' => 1], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node', 'paragraph'), [], reach: Bridge\Usage\Reach::Direct)->usages));
    }

    /**
     * Sections are carriers, as entity types are.
     */
    public function testSectionCarrier(): void
    {
        $usage = self::layout();
        $carriers = self::types(Bridge\Node\LayoutSectionNode::NODE_TYPE, 'block_content');

        $uses = $usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), $carriers)->usages;
        self::assertSame(['drupal:entity:media:1' => 3, 'drupal:entity:node:2' => 3], self::hops($uses));
        self::assertSame(Id\NodeId::list(['drupal:section:node:1:0', 'drupal:entity:block_content:1']), $uses[0]->trail->ids());
        // not a carrier, a section is listed, with the section type and layout
        $uses = $usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), self::types('block_content'))->usages;
        self::assertSame(['drupal:section:node:1:0' => 1, 'drupal:section:node:1:1' => 1, 'drupal:entity:media:1' => 3, 'drupal:entity:node:2' => 3], self::hops($uses));
        $props = Bridge\Props\DrupalNodeProps::of($uses[0]->end->props);
        self::assertSame([Bridge\Node\LayoutSectionNode::NODE_TYPE, 'layout_onecol'], [$props->type, $props->bundle]);
        self::assertInstanceOf(Bridge\Node\LayoutSectionNode::class, $uses[0]->end->node);
        // and Used by lists the paragraph when there are no anchors
        self::assertSame(['drupal:entity:block_content:1' => 1, 'drupal:section:node:1:0' => 2, 'drupal:entity:node:1' => 3], self::hops($usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [], [])->usages));
        self::assertSame(['drupal:entity:node:1' => 3], self::hops($usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [], $carriers)->usages));
    }

    /**
     * A section can be an anchor.
     */
    public function testSectionAnchor(): void
    {
        $usage = self::layout();

        // the search stops at the section, so the section uses the image, not
        // the page
        self::assertSame(['drupal:section:node:1:0' => 2], self::hops($usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node', Bridge\Node\LayoutSectionNode::NODE_TYPE))->usages));
        self::assertSame(['drupal:section:node:1:0' => 1, 'drupal:section:node:1:1' => 1], self::hops($usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node', Bridge\Node\LayoutSectionNode::NODE_TYPE), [])->usages));
        // the section layouts are the section bundles. Sections of one layout
        // are anchors, and the search passes the other sections.
        $twocol = [Filter\Selector::ofProps(['type' => 'node']), Filter\Selector::ofProps(['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE, 'bundle' => 'layout_twocol_section'])];
        self::assertSame(['drupal:section:node:1:1' => 2], self::hops($usage->usedBy(Id\NodeId::of('drupal:entity:node:2'), $twocol)->usages));
        self::assertSame(['drupal:entity:node:1' => 3], self::hops($usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), $twocol)->usages));
    }

    /**
     * Carriers are listed when the carriers are not selected as carriers.
     */
    public function testCarriersListed(): void
    {
        self::assertSame(['drupal:entity:paragraph:11' => 1, 'drupal:entity:paragraph:10' => 2, 'drupal:entity:media:1' => 3], self::hops($this->usage->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), [])->usages));
    }

    /**
     * Without anchors, everything except carriers is a user.
     */
    public function testNoAnchors(): void
    {
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:node:3' => 2, 'drupal:entity:node:1' => 3, 'drupal:entity:node:4' => 5, 'drupal:entity:node:5' => 6], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [], self::types('paragraph'))->usages));
    }

    /**
     * Carriers become anchors when the carrier type is an anchor.
     */
    public function testCarrierTypeAnchor(): void
    {
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:paragraph:10' => 1], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node', 'paragraph'))->usages));
    }

    /**
     * An anchor is used by anchors.
     */
    public function testAnchorUsedByAnchors(): void
    {
        self::assertSame(['drupal:entity:node:4' => 2], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:node:1'), self::types('node'))->usages));
    }

    /**
     * Anchors of one bundle.
     */
    public function testBundleAnchors(): void
    {
        // articles alone: the article that uses the image, and past the pages,
        // the article that references a page that uses the image
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:node:5' => 6], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [Filter\Selector::ofProps(['type' => 'node', 'bundle' => 'article'])])->usages));
    }

    /**
     * Any property can select anchors.
     */
    public function testPropertyAnchors(): void
    {
        self::assertSame(['drupal:entity:node:2' => 1, 'drupal:entity:paragraph:10' => 1], self::hops($this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), [Filter\Selector::ofProps(['bundle' => 'accordion_item']), Filter\Selector::ofProps(['entityId' => '2'])])->usages));
    }

    /**
     * Profiling is opt-in.
     */
    public function testProfilingOff(): void
    {
        $result = $this->usage->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'));
        self::assertNull($result->search);
        self::assertNull($result->totalMs());
        self::assertSame([[], []], array_map(static fn (Bridge\Usage\Usage $u): array => $u->timings, $result->usages));
    }

    /**
     * Profiling times the search and each lookup.
     */
    public function testProfiling(): void
    {
        $result = $this->usage->withProfiling(Bridge\Profile\Profiling::Timings)->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'));

        self::assertSame('reachable(drupal:entity:media:1, In, 10 hops)', $result->search?->query);
        self::assertGreaterThan(0.0, $result->search->ms);
        self::assertNull($result->search->store);
        // drupal:entity:node:2 > drupal:entity:media:1 directly;
        // drupal:entity:node:1 > drupal:entity:paragraph:11 >
        // drupal:entity:paragraph:10 > drupal:entity:media:1
        self::assertSame(['fewestHops(drupal:entity:node:2, drupal:entity:media:1, 1 hop)'], array_map(static fn (Bridge\Profile\Timing $t): string => $t->query, $result->usages[0]->timings));
        self::assertCount(3, $result->usages[1]->timings);
        self::assertGreaterThanOrEqual($result->search->ms, $result->totalMs());
    }

    /**
     * A lookup that two rows share is timed once.
     */
    public function testSharedLookup(): void
    {
        $result = $this->usage->withProfiling(Bridge\Profile\Profiling::Timings)->uses(Id\NodeId::of('drupal:entity:node:1'), self::types('node'), []);

        // drupal:entity:paragraph:11, drupal:entity:paragraph:10 and
        // drupal:entity:media:1 share the first references
        self::assertSame([[false], [true, false], [true, true, false]], array_map(
            static fn (Bridge\Usage\Usage $u): array => array_map(static fn (Bridge\Profile\Timing $t): bool => $t->shared, $u->timings),
            $result->usages,
        ));
    }

    /**
     * The figures of the store itself are opt-in.
     */
    public function testStoreFiguresOff(): void
    {
        $result = $this->usage->withProfiling(Bridge\Profile\Profiling::Store)->usedBy(Id\NodeId::of('drupal:entity:media:1'), self::types('node'));

        // the SQL adapter reports what the query read
        self::assertInstanceOf(Profile\GraphLoad::class, $result->search->store);
        self::assertNotNull($result->usages[0]->timings[0]->store);
    }

    /**
     * A page laid out in two sections.
     *
     * The first section has an inline block with an image. The second section
     * has an inline block that references an article.
     */
    /**
     * The id of the edge between two plain nodes.
     */
    private static function edge(string $from, string $to): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node(Id\NodeId::of($from)), new Node\Node(Id\NodeId::of($to)));
    }

    private static function layout(): Bridge\Usage\UsageResolver
    {
        $graph = self::graph();
        $section = static fn (int $delta, string $layout): array => ['type' => Bridge\Node\LayoutSectionNode::NODE_TYPE, 'bundle' => $layout, 'kind' => Bridge\Node\EntityKind::Embedded->value, 'delta' => $delta];
        $graph->import(
            Node\Nodes::fromArray([
                'drupal:entity:node:1' => self::entity('node', 'page', 1),
                'drupal:section:node:1:0' => $section(0, 'layout_onecol'),
                'drupal:section:node:1:1' => $section(1, 'layout_twocol_section'),
                'drupal:entity:block_content:1' => self::entity('block_content', 'media', 1, Bridge\Node\EntityKind::Embedded),
                'drupal:entity:block_content:2' => self::entity('block_content', 'text', 2, Bridge\Node\EntityKind::Embedded),
                'drupal:entity:media:1' => self::entity('media', 'image', 1),
                'drupal:entity:node:2' => self::entity('node', 'article', 2),
            ]),
            self::edges([
                ['drupal:entity:node:1', 'drupal:section:node:1:0', ['relation' => 'section', 'field' => 'layout_builder__layout']],
                ['drupal:entity:node:1', 'drupal:section:node:1:1', ['relation' => 'section', 'field' => 'layout_builder__layout']],
                ['drupal:section:node:1:0', 'drupal:entity:block_content:1', ['relation' => 'component', 'region' => 'content']],
                ['drupal:section:node:1:1', 'drupal:entity:block_content:2', ['relation' => 'component', 'region' => 'second']],
                ['drupal:entity:block_content:1', 'drupal:entity:media:1', ['relation' => 'reference', 'field' => 'field_media']],
                ['drupal:entity:block_content:2', 'drupal:entity:node:2', ['relation' => 'reference', 'field' => 'field_related']],
            ]),
        );

        return new Bridge\Usage\UsageResolver($graph);
    }

    /**
     * A selector of each type.
     *
     * @return list<Filter\Selector>
     */
    private static function types(string ...$types): array
    {
        return array_map(static fn (string $type): Filter\Selector => Filter\Selector::ofProps(['type' => $type]), array_values($types));
    }

    private static function graph(): AdapterGraphStore
    {
        $adapter = new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));
        $adapter->setNodeFactory(new Bridge\Node\DrupalNodeFactory());
        $graph = new AdapterGraphStore($adapter);
        $graph->ensureSchema();

        return $graph;
    }

    /**
     * @return array<string, string>
     */
    private static function entity(string $type, string $bundle, int $id, ?Bridge\Node\EntityKind $kind = null): array
    {
        return ['type' => $type, 'kind' => ($kind ?? ('paragraph' === $type ? Bridge\Node\EntityKind::Embedded : Bridge\Node\EntityKind::Entity))->value, 'entityType' => $type, 'entityId' => (string) $id, 'bundle' => $bundle];
    }

    /**
     * @param list<Bridge\Usage\Usage> $usages
     *
     * @return array<string, int>
     */
    private static function hops(array $usages): array
    {
        $hops = [];
        foreach ($usages as $usage) {
            $hops[$usage->end->node->id()->value] = $usage->hops;
        }

        return $hops;
    }

    /**
     * @param list<array{0: string, 1: string, 2?: array<string,mixed>}> $edges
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
