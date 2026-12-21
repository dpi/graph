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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );

        self::assertSame([['node:1', 'media:2', ['relation', 'field', 'langcode', 'current', 'references']]], array_map(
            static fn (array $edge): array => [$edge[0], $edge[1], array_keys($edge[2])],
            self::values($edges->edges()),
        ));
        self::assertSame(['relation' => 'reference', 'field' => 'field_hero', 'langcode' => '*', 'current' => true, 'references' => ['reference:field_hero:*:current']], self::values($edges->edges())[0][2]);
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('media:2'),
            to: Id\NodeId::of('file:3'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'thumbnail',
            langcode: 'en',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future),
        );

        self::assertCount(1, $edges);
        self::assertSame(['relation' => 'reference', 'field' => 'field_media_image,thumbnail', 'langcode' => 'en', 'current' => true, 'future' => true, 'references' => ['reference:field_media_image:en:current', 'reference:thumbnail:en:future']], self::values($edges->edges())[0][2]);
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::OWNER,
            field: 'uid',
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::LAST_MODIFIED_BY,
            field: null,
            langcode: 'en',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::LAST_MODIFIED_BY,
            field: null,
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::CREATED_BY,
            field: null,
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::CREATED_BY,
            field: null,
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('user:2'),
            relation: Bridge\Source\Edge\Relation::REVISED_BY,
            field: null,
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::none(),
        );

        self::assertSame(
            ['relation' => 'owner,last-modified-by,created-by,revised-by', 'field' => 'uid', 'langcode' => '*', 'past' => true, 'current' => true, 'future' => true, 'references' => ['created-by::fr:current+future', 'last-modified-by::en:current', 'last-modified-by::fr:past', 'owner:uid:*:current', 'revised-by::fr:none']],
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
            props: ['region' => 'first'],
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('section:1'),
            to: Id\NodeId::of('block:2'),
            relation: Bridge\Source\Edge\Relation::COMPONENT,
            field: null,
            langcode: '*',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future),
            props: ['region' => 'second'],
        );

        self::assertSame(
            ['relation' => 'component', 'langcode' => '*', 'current' => true, 'future' => true, 'references' => ['component::*:current+future'], 'region' => 'first,second'],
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:2'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:3'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: 'fr',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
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
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
        );
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: Id\NodeId::of('node:1'),
            to: Id\NodeId::of('media:99'),
            relation: Bridge\Source\Edge\Relation::REFERENCE,
            field: 'field_hero',
            langcode: '*',
            in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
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
        foreach ([Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future] as $state) {
            $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: Id\NodeId::of('url:alias'),
                to: Id\NodeId::of('url:node/1'),
                relation: Bridge\Source\Edge\Relation::ALIAS,
                field: null,
                langcode: 'en',
                in: Bridge\Revision\RevisionStates::of($state),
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
     * Tests that `past` and `future` are written only when true.
     */
    public function testFlags(): void
    {
        $edges = new Bridge\Source\Edge\EdgeSet(['en']);
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(from: Id\NodeId::of('node:1'), to: Id\NodeId::of('media:2'), relation: Bridge\Source\Edge\Relation::REFERENCE, field: 'field_video', langcode: 'en', in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current));
        $edges[] = new Bridge\Source\Edge\DrupalEntityReferenceEdge(from: Id\NodeId::of('node:1'), to: Id\NodeId::of('media:3'), relation: Bridge\Source\Edge\Relation::REFERENCE, field: 'field_video', langcode: 'en', in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Future));
        $props = \array_column(self::values($edges->edges()), 2);

        self::assertArrayNotHasKey('past', $props[0]);
        self::assertArrayNotHasKey('future', $props[0]);
        self::assertTrue($props[0]['current']);
        self::assertTrue($props[1]['past']);
        self::assertFalse($props[1]['current']);
        self::assertTrue($props[1]['future']);
        self::assertFalse(Bridge\Source\Edge\ReferenceEdgeProps::of($props[0])->future);
        self::assertTrue(Bridge\Source\Edge\ReferenceEdgeProps::of($props[1])->future);
    }
}
