<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Source\Embed;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Embed\UuidEmbeds::class)]
#[CoversClass(Bridge\Source\Embed\UuidEmbed::class)]
final class UuidEmbedsTest extends TestCase
{
    private const MEDIA = '11111111-1111-4111-8111-111111111111';
    private const NODE = '22222222-2222-4222-8222-222222222222';
    private const GONE = '00000000-0000-4000-8000-000000000000';

    /**
     * Each entity type and uuid once.
     */
    public function testOnce(): void
    {
        $embeds = self::embeds();

        self::assertSame(['media', 'node'], $embeds->entityTypeIds());
        self::assertSame([self::MEDIA], $embeds->uuids('media'));
        self::assertSame([self::NODE, self::GONE], $embeds->uuids('node'));
        self::assertSame([], $embeds->uuids('user'));
    }

    /**
     * An edge per embed of a uuid with an id.
     */
    public function testEdgePerEmbed(): void
    {
        $embeds = self::embeds();

        self::assertEquals([
            new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: Id\NodeId::of('drupal:entity:node:1'),
                to: Id\NodeId::of('drupal:entity:node:7'),
                relation: Bridge\Source\Edge\Relation::EMBED,
                field: 'body',
                langcode: 'en',
                in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
            ),
            new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: Id\NodeId::of('drupal:entity:node:2'),
                to: Id\NodeId::of('drupal:entity:node:7'),
                relation: Bridge\Source\Edge\Relation::EMBED,
                field: 'body',
                langcode: '*',
                in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future),
            ),
        ], iterator_to_array($embeds->edges('node', [self::NODE => 7]), false));
        self::assertEquals(
            [new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: Id\NodeId::of('drupal:entity:node:1'),
                to: Id\NodeId::of('drupal:entity:media:3'),
                relation: Bridge\Source\Edge\Relation::EMBED,
                field: 'body',
                langcode: 'en',
                in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
            )],
            iterator_to_array($embeds->edges('media', [self::MEDIA => '3', self::NODE => 7]), false),
            'Only the entity type asked for',
        );
        self::assertSame([], iterator_to_array($embeds->edges('node', []), false));
    }

    private static function embeds(): Bridge\Source\Embed\UuidEmbeds
    {
        $embeds = new Bridge\Source\Embed\UuidEmbeds();
        $embeds->add(new Bridge\Source\Embed\UuidEmbed(Id\NodeId::of('drupal:entity:node:1'), 'media', self::MEDIA, 'body', 'en', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current)));
        $embeds->add(new Bridge\Source\Embed\UuidEmbed(Id\NodeId::of('drupal:entity:node:1'), 'node', self::NODE, 'body', 'en', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current)));
        $embeds->add(new Bridge\Source\Embed\UuidEmbed(Id\NodeId::of('drupal:entity:node:2'), 'node', self::NODE, 'body', '*', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)));
        $embeds->add(new Bridge\Source\Embed\UuidEmbed(Id\NodeId::of('drupal:entity:node:2'), 'node', self::GONE, 'body', '*', Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Future)));

        return $embeds;
    }
}
