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

#[CoversClass(Bridge\Source\Edge\EdgeMerge::class)]
final class EdgeMergeTest extends TestCase
{
    /**
     * The edges of two origins merge as the references of one origin.
     */
    public function testTwoOrigins(): void
    {
        $merge = new Bridge\Source\Edge\EdgeMerge();

        self::assertSame(
            ['relation' => 'alias,redirect', 'langcode' => '*', 'default' => true, 'latest' => true],
            $merge->edge(
                Props\EdgeProps::of(['relation' => 'alias', 'langcode' => 'en', 'default' => true, 'latest' => true]),
                Props\EdgeProps::of(['relation' => 'redirect', 'langcode' => 'fr', 'default' => false, 'latest' => true]),
            )->toArray(),
        );
        self::assertSame(
            ['relation' => 'alias', 'langcode' => 'en', 'default' => true, 'latest' => false],
            $merge->edge(Props\EdgeProps::of(['relation' => 'alias', 'langcode' => 'en', 'default' => false, 'latest' => false]), Props\EdgeProps::of(['relation' => 'alias', 'langcode' => 'en', 'default' => true, 'latest' => false]))->toArray(),
            'The same relation once, the same language kept',
        );
    }

    /**
     * Fields and the other list props merge as lists.
     */
    public function testLists(): void
    {
        self::assertSame(
            ['relation' => 'reference,owner', 'field' => 'field_editor,uid', 'langcode' => 'en', 'region' => 'first,second'],
            (new Bridge\Source\Edge\EdgeMerge())->edge(
                Props\EdgeProps::of(['relation' => 'reference', 'field' => 'field_editor', 'langcode' => 'en', 'region' => 'first']),
                Props\EdgeProps::of(['relation' => 'owner,reference', 'field' => 'uid', 'langcode' => 'en', 'region' => 'second']),
            )->toArray(),
            'Each value once, in order; a list only one edge has is kept',
        );
    }

    /**
     * References merge by relation, field and language.
     */
    public function testReferences(): void
    {
        self::assertSame(
            ['relation' => 'alias,canonical', 'langcode' => '*', 'default' => true, 'latest' => true, 'references' => ['alias::en:default+latest', 'alias::fr:latest', 'canonical::*:none']],
            (new Bridge\Source\Edge\EdgeMerge())->edge(
                Props\EdgeProps::of(['relation' => 'alias', 'langcode' => 'en', 'default' => true, 'latest' => false, 'references' => ['alias::en:default', 'canonical::*:none']]),
                Props\EdgeProps::of(['relation' => 'alias,canonical', 'langcode' => 'fr', 'default' => false, 'latest' => true, 'references' => ['alias::fr:latest', 'alias::en:latest']]),
            )->toArray(),
        );
    }

    /**
     * The node props are the later node props.
     */
    public function testNodeProps(): void
    {
        self::assertSame(['url' => 'b', 'title' => 'T'], (new Bridge\Source\Edge\EdgeMerge())->node(Props\NodeProps::of(['url' => 'a', 'title' => 'T']), Props\NodeProps::of(['url' => 'b']))->toArray());
    }
}
