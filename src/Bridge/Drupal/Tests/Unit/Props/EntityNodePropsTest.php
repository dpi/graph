<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Props;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Props\EntityNodeProps::class)]
final class EntityNodePropsTest extends TestCase
{
    /**
     * An entity node.
     */
    public function testOf(): void
    {
        $props = Bridge\Props\EntityNodeProps::of([
            'type' => 'node',
            'kind' => Bridge\Node\EntityKind::Embedded->value,
            'entityType' => 'node',
            'bundle' => 'page',
            'entityId' => '12',
            'present' => true,
            'hasCurrent' => false,
            'hasFuture' => true,
        ]);

        self::assertSame('page', $props->bundle);
        self::assertSame(Bridge\Entity\EntityId::of('node', 12), $props->entity);
        self::assertSame(Bridge\Node\EntityKind::Embedded, $props->kind);
        self::assertTrue($props->present);
        self::assertFalse($props->hasCurrent);
        self::assertTrue($props->hasFuture);
        self::assertNull($props->hasPast, 'Not recorded');
        self::assertSame('hasFuture', Bridge\Props\EntityNodeProps::stateProp(Bridge\Revision\RevisionState::Future));
    }

    /**
     * An entity named by the entity id only.
     */
    public function testIdOnly(): void
    {
        $props = Bridge\Node\DrupalEntityNode::idProps(Id\NodeId::of('drupal:entity:media:3'));

        self::assertSame(['type' => 'media', 'entityType' => 'media', 'entityId' => '3'], $props->toArray());
        self::assertSame(Bridge\Entity\EntityId::of('media', 3), $props->entity);
        self::assertNull($props->kind);
        self::assertNull($props->present, 'Only a loaded entity is present');
        self::assertNull($props->hasCurrent);
        self::assertNull(Bridge\Props\EntityNodeProps::of(['entityType' => 'node'])->entity);
    }
}
