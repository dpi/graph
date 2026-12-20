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
        $props = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', Bridge\Source\Edge\EdgeSet::LANGCODE_ALL, latest: false);

        self::assertSame([Bridge\Source\Edge\Relation::REFERENCE], $props->relations);
        self::assertSame(['field_tags'], $props->fields);
        self::assertTrue($props->everyLanguage);
        self::assertTrue($props->default);
        self::assertFalse($props->latest);
        self::assertSame(['reference:field_tags:*:default'], $props->references);

        $read = Bridge\Source\Edge\ReferenceEdgeProps::of(Props\EdgeProps::of(['field' => 'field_a,,field_b', 'langcode' => 'en']));
        self::assertSame([], $read->relations);
        self::assertSame(['field_a', 'field_b'], $read->fields);
        self::assertFalse($read->everyLanguage);
        self::assertFalse($read->default, 'No revision is no default revision');
        self::assertSame([], $read->references);
    }

    /**
     * The `past` prop is written only when a past revision contains the reference, and is kept when edges are merged.
     */
    public function testPast(): void
    {
        $props = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en', default: false, latest: false, past: true);
        self::assertTrue($props->past);
        self::assertTrue($props->toArray()['past'] ?? null);
        self::assertSame(['reference:field_tags:en:past'], $props->references);
        self::assertArrayNotHasKey('past', Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en')->toArray());
        self::assertSame('reference:field_tags:en:none', Bridge\Source\Edge\References::of(Bridge\Source\Edge\Relation::REFERENCE, 'field_tags', 'en', false, false));

        self::assertSame(
            ['reference:field_tags:en:past+default', 'reference:field_tags:fr:latest'],
            Bridge\Source\Edge\References::merge(['reference:field_tags:en:past', 'reference:field_tags:fr:latest'], ['reference:field_tags:en:default']),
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
        self::assertSame(['canonical::en:default+latest'], $props->references);
    }

    /**
     * Reference edges merge.
     */
    public function testMerge(): void
    {
        $merged = Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::REFERENCE, 'field_a', 'en')->merge(Bridge\Source\Edge\References::edge(Bridge\Source\Edge\Relation::OWNER, 'uid', 'fr', default: false));

        self::assertSame([Bridge\Source\Edge\Relation::REFERENCE, Bridge\Source\Edge\Relation::OWNER], $merged->relations);
        self::assertSame(['field_a', 'uid'], $merged->fields);
        self::assertSame(Bridge\Source\Edge\EdgeSet::LANGCODE_ALL, $merged->langcode);
        self::assertTrue($merged->default);
        self::assertTrue($merged->latest);
        self::assertSame(['owner:uid:fr:latest', 'reference:field_a:en:default+latest'], $merged->references);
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
