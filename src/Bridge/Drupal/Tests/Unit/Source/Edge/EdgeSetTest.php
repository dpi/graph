<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Source\Edge;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Edge\EdgeSet::class)]
#[CoversClass(Bridge\Source\Edge\DrupalEntityReferenceEdge::class)]
final class EdgeSetTest extends TestCase
{
    /**
     * One reference is one edge.
     */
    public function testOneReference(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en', 'fr']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: Bridge\Source\Edge\EdgeSet::LANGCODE_ALL,
            default: true,
            latest: true,
        );

        self::assertSame([['node:1', 'media:2', ['relation', 'field', 'langcode', 'default', 'latest', 'references']]], array_map(
            static fn (array $edge): array => [$edge[0], $edge[1], array_keys($edge[2])],
            self::values($edges->edges()),
        ));
        self::assertSame(['relation' => 'reference', 'field' => 'field_hero', 'langcode' => '*', 'default' => true, 'latest' => true, 'references' => ['reference:field_hero:*:default+latest']], self::values($edges->edges())[0][2]);
    }

    /**
     * References between the same nodes merge.
     */
    public function testSameNodes(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en', 'fr']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('media:2'),
            to: Id\NodeId::of('file:3'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_media_image',
            langcode: 'en',
            default: true,
            latest: false,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('media:2'),
            to: Id\NodeId::of('file:3'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'thumbnail',
            langcode: 'en',
            default: false,
            latest: true,
        );

        self::assertCount(1, $edges);
        self::assertSame(['relation' => 'reference', 'field' => 'field_media_image,thumbnail', 'langcode' => 'en', 'default' => true, 'latest' => true, 'forward' => true, 'references' => ['reference:field_media_image:en:default', 'reference:thumbnail:en:latest']], self::values($edges->edges())[0][2]);
    }

    /**
     * References keep the languages and revisions of each field.
     */
    public function testFieldLanguagesRevisions(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en', 'fr']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::OWNER,
            field: 'uid',
            langcode: 'en',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::OWNER,
            field: 'uid',
            langcode: 'fr',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::LAST_MODIFIED_BY,
            field: null,
            langcode: 'en',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::LAST_MODIFIED_BY,
            field: null,
            langcode: 'fr',
            default: true,
            latest: false,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::CREATED_BY,
            field: null,
            langcode: 'fr',
            default: true,
            latest: false,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::CREATED_BY,
            field: null,
            langcode: 'fr',
            default: false,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::REVISED_BY,
            field: null,
            langcode: 'fr',
            default: false,
            latest: false,
        );

        self::assertSame(
            ['relation' => 'owner,last-modified-by,created-by,revised-by', 'field' => 'uid', 'langcode' => '*', 'default' => true, 'latest' => true, 'forward' => true, 'references' => ['created-by::fr:default+latest', 'last-modified-by::en:default+latest', 'last-modified-by::fr:default', 'owner:uid:*:default+latest', 'revised-by::fr:none']],
            self::values($edges->edges())[0][2],
            'One edge, each relation, field and language once, in every language when in each in the same revisions; a field only for a relation a field contains',
        );
    }

    /**
     * The props of a relation merge as lists.
     */
    public function testRelationProps(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('section:1'),
            to: Id\NodeId::of('block:2'),
            relation: Bridge\Source\Edge\Relation::COMPONENT,
            field: null,
            langcode: '*',
            default: true,
            latest: true,
            props: ['region' => 'first'],
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('section:1'),
            to: Id\NodeId::of('block:2'),
            relation: Bridge\Source\Edge\Relation::COMPONENT,
            field: null,
            langcode: '*',
            default: false,
            latest: true,
            props: ['region' => 'second'],
        );

        self::assertSame(
            ['relation' => 'component', 'langcode' => '*', 'default' => true, 'latest' => true, 'forward' => true, 'references' => ['component::*:default+latest'], 'region' => 'first,second'],
            self::values($edges->edges())[0][2],
        );
    }

    /**
     * An edge in every language has the langcode for all languages.
     */
    public function testEveryLanguage(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en', 'fr']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'en',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'fr',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:3'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'fr',
            default: true,
            latest: true,
        );

        $langcodes = [];
        foreach ($edges->edges() as $edge => $props) {
            $langcodes[$edge->to->id()->value] = $props['langcode'];
        }
        self::assertSame(['media:2' => '*', 'media:3' => 'fr'], $langcodes);
    }

    /**
     * A site with one language has only shared edges.
     */
    public function testOneLanguage(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'en',
            default: true,
            latest: true,
        );

        self::assertSame('*', self::values($edges->edges())[0][2]['langcode']);
    }

    /**
     * Edges to unknown nodes are skipped.
     */
    public function testUnknownNodes(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: '*',
            default: true,
            latest: true,
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:99'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: '*',
            default: true,
            latest: true,
        );

        $to = array_column(self::values($edges->edges(static fn (Id\NodeId $id): bool => 'media:99' !== $id->value)), 1);
        self::assertSame(['media:2'], $to);
    }

    /**
     * A merged reference keeps the origin.
     */
    public function testMergeOrigin(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        foreach ([true, false] as $default) {
            $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: Id\NodeId::of('url:alias'),
                to: Id\NodeId::of('url:node/1'),
                relation: Bridge\Source\Edge\Relation::ALIAS,
                field: null,
                langcode: 'en',
                default: $default,
                latest: true,
                origin: Id\NodeId::of('node:1'),
            );
        }

        $added = iterator_to_array($edges->added(), false);
        self::assertCount(1, $added);
        self::assertSame('node:1', $added[0]->origin()->value);
    }

    /**
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return list<array{0: string, 1: string, 2: array<string,mixed>}>
     *   the ends and properties of each edge
     */
    private static function values(iterable $edges): array
    {
        $values = [];
        foreach ($edges as $edge => $props) {
            $values[] = [$edge->from->id()->value, $edge->to->id()->value, $props->toArray()];
        }

        return $values;
    }

    /**
     * An edge is forward when a forward revision contains the edge, and not when one revision is both default and latest.
     */
    public function testForward(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(from: Id\NodeId::of('node:1'), to: Id\NodeId::of('media:2'), relation: Bridge\Source\Edge\Relation::REFERENCE, field: 'field_video', langcode: 'en', default: true, latest: true);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(from: Id\NodeId::of('node:1'), to: Id\NodeId::of('media:3'), relation: Bridge\Source\Edge\Relation::REFERENCE, field: 'field_video', langcode: 'en', default: false, latest: true);
        $props = \array_column(self::values($edges->edges()), 2);

        self::assertArrayNotHasKey('forward', $props[0]);
        self::assertTrue($props[1]['forward']);
        self::assertFalse(Bridge\Source\Edge\ReferenceEdgeProps::of($props[0])->forward);
    }
}
