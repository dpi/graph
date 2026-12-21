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
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Edge\ReferenceEdgeProps::class)]
final class ReferenceEdgePropsTest extends TestCase
{
    /**
     * A reference edge.
     */
    public function testEdge(): void
    {
        $props = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', Bridge\Source\Edge\EdgeSet::LANGCODE_ALL);

        self::assertSame([Bridge\Source\Edge\Relation::REFERENCE], $props->relations);
        self::assertSame(['field_tags'], $props->fields);
        self::assertTrue($props->everyLanguage);
        self::assertTrue($props->current);
        self::assertFalse($props->future);
        self::assertSame(['reference:field_tags:*:current'], $props->references);

        $read = Bridge\Source\Edge\ReferenceEdgeProps::of(Props\EdgeProps::of(['field' => 'field_a,,field_b', 'langcode' => 'en']));
        self::assertSame([], $read->relations);
        self::assertSame(['field_a', 'field_b'], $read->fields);
        self::assertFalse($read->everyLanguage);
        self::assertFalse($read->current, 'No revision is no current revision');
        self::assertSame([], $read->references);
    }

    /**
     * The `past` and `future` props are written only when a revision in the state contains the reference, and are kept when edges are merged.
     */
    public function testPast(): void
    {
        $props = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past));
        self::assertTrue($props->past);
        self::assertTrue($props->toArray()['past'] ?? null);
        self::assertSame(['reference:field_tags:en:past'], $props->references);
        self::assertArrayNotHasKey('past', Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en')->toArray());
        self::assertArrayNotHasKey('future', $props->toArray());
        self::assertTrue(Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future))->future);
        self::assertSame('reference:field_tags:en:none', Bridge\Source\Edge\References::of(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en', Bridge\Revision\RevisionStates::none()));

        self::assertSame(
            ['reference:field_tags:en:past+current', 'reference:field_tags:fr:future'],
            Bridge\Source\Edge\References::merge(['reference:field_tags:en:past', 'reference:field_tags:fr:future'], ['reference:field_tags:en:current']),
        );
    }

    /**
     * An edge that no field contains.
     */
    public function testEdgeNoField(): void
    {
        $props = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::CANONICAL, null, 'en');

        self::assertSame([Bridge\Source\Edge\Relation::CANONICAL], $props->relations);
        self::assertSame([], $props->fields);
        self::assertArrayNotHasKey('field', $props->toArray());
        self::assertSame(['canonical::en:current'], $props->references);
    }

    /**
     * Reference edges merge.
     */
    public function testMerge(): void
    {
        $merged = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_a', 'en')->merge(Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::OWNER, 'uid', 'fr', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)));

        self::assertSame([Bridge\Source\Edge\Relation::REFERENCE, Bridge\Source\Edge\Relation::OWNER], $merged->relations);
        self::assertSame(['field_a', 'uid'], $merged->fields);
        self::assertSame(Bridge\Source\Edge\EdgeSet::LANGCODE_ALL, $merged->langcode);
        self::assertTrue($merged->current);
        self::assertTrue($merged->future);
        self::assertSame(['owner:uid:fr:future', 'reference:field_a:en:current'], $merged->references);
    }

    /**
     * The list props of a relation.
     */
    public function testRelationLists(): void
    {
        $props = Bridge\Source\Edge\ReferenceEdgeProps::of(Props\EdgeProps::of(['relation' => 'component', 'region' => 'first,second', 'viewMode' => 'teaser', 'component' => 'body']));

        self::assertSame(['first', 'second'], $props->regions);
        self::assertSame(['teaser'], $props->viewModes);
        self::assertSame(['body'], $props->components);
    }
}
