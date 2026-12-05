<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Html;

use Dpi\Graph\Bridge\Drupal as Bridge;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Html\HtmlEmbeds::class)]
#[CoversClass(Bridge\Html\EmbeddedEntity::class)]
final class HtmlEmbedsTest extends TestCase
{
    /**
     * Media and entity embeds.
     */
    public function testMediaAndEntityEmbeds(): void
    {
        $html = <<<'HTML'
            <p>Our speakers.</p>
            <drupal-media data-entity-type="media" data-entity-uuid="11111111-1111-4111-8111-111111111111" data-view-mode="default"></drupal-media>
            <drupal-entity data-entity-type="node" data-entity-uuid="22222222-2222-4222-8222-222222222222" data-embed-button="content" data-entity-embed-display="entity_reference:entity_reference_label"></drupal-entity>
            <p><drupal-entity data-entity-type="node" data-entity-id="7" data-view-mode="teaser"></drupal-entity></p>
            HTML;

        self::assertEquals([
            new Bridge\Html\EmbeddedEntity('media', '11111111-1111-4111-8111-111111111111', null),
            new Bridge\Html\EmbeddedEntity('node', '22222222-2222-4222-8222-222222222222', null),
            new Bridge\Html\EmbeddedEntity('node', null, '7'),
        ], Bridge\Html\HtmlEmbeds::of($html));
    }

    /**
     * Only one element.
     */
    public function testOnlyOneElement(): void
    {
        $html = '<drupal-media data-entity-type="media" data-entity-uuid="11111111-1111-4111-8111-111111111111"></drupal-media>'
            . '<drupal-entity data-entity-type="node" data-entity-id="7" data-view-mode="full"></drupal-entity>';

        self::assertEquals([new Bridge\Html\EmbeddedEntity('media', '11111111-1111-4111-8111-111111111111', null)], Bridge\Html\HtmlEmbeds::of($html, Bridge\Html\HtmlEmbeds::MEDIA));
        self::assertEquals([new Bridge\Html\EmbeddedEntity('node', null, '7')], Bridge\Html\HtmlEmbeds::of($html, Bridge\Html\HtmlEmbeds::ENTITY));
    }

    /**
     * The uuid wins over the id.
     */
    public function testUuidOverId(): void
    {
        self::assertEquals(
            [new Bridge\Html\EmbeddedEntity('node', '22222222-2222-4222-8222-222222222222', null)],
            Bridge\Html\HtmlEmbeds::of('<drupal-entity data-entity-type="node" data-entity-uuid="22222222-2222-4222-8222-222222222222" data-entity-id="7" data-view-mode="full"></drupal-entity>'),
        );
    }

    /**
     * Each embed is listed once.
     */
    public function testListedOnce(): void
    {
        $media = '<drupal-media data-entity-type="media" data-entity-uuid="11111111-1111-4111-8111-111111111111"></drupal-media>';

        self::assertEquals(
            [new Bridge\Html\EmbeddedEntity('media', '11111111-1111-4111-8111-111111111111', null)],
            Bridge\Html\HtmlEmbeds::of($media . '<p>Again:</p>' . $media),
        );
    }

    /**
     * Skips what the filters skip.
     */
    public function testFilterSkips(): void
    {
        self::assertSame([], Bridge\Html\HtmlEmbeds::of(<<<'HTML'
            <drupal-media data-entity-uuid="11111111-1111-4111-8111-111111111111"></drupal-media>
            <drupal-media data-entity-type="node" data-entity-uuid="11111111-1111-4111-8111-111111111111"></drupal-media>
            <drupal-media data-entity-type="media" data-entity-uuid="  "></drupal-media>
            <drupal-media data-entity-type="media" data-entity-id="3"></drupal-media>
            <drupal-entity data-entity-type="node" data-entity-uuid="22222222-2222-4222-8222-222222222222"></drupal-entity>
            <drupal-entity data-entity-uuid="22222222-2222-4222-8222-222222222222" data-view-mode="full"></drupal-entity>
            <drupal-entity data-entity-type="node" data-view-mode="full"></drupal-entity>
            HTML));
    }

    /**
     * Text without embeds has no embeds.
     */
    public function testNoEmbeds(): void
    {
        self::assertSame([], Bridge\Html\HtmlEmbeds::of(''));
        self::assertSame([], Bridge\Html\HtmlEmbeds::of('data-entity-uuid="11111111-1111-4111-8111-111111111111"'));
        self::assertSame([], Bridge\Html\HtmlEmbeds::of('<p><img src="/sites/default/files/a.jpg" alt=""></p>'));
    }
}
