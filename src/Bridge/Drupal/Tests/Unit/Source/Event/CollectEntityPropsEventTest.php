<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Tests\Unit\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Event\CollectEntityPropsEvent::class)]
final class CollectEntityPropsEventTest extends TestCase
{
    /**
     * Listeners add props after the base props, and may replace their own.
     */
    public function testSet(): void
    {
        $event = self::event();
        $event->set('label', 'First');
        $event->set('uuid', 'abc');
        $event->set('label', 'Second');

        self::assertSame(['type' => 'node', 'entityType' => 'node', 'label' => 'Second', 'uuid' => 'abc'], $event->props());
        self::assertSame('drupal:entity:node:1', $event->node->id()->value);
    }

    /**
     * A base prop cannot be changed.
     */
    public function testSetBase(): void
    {
        $event = self::event();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The entity node prop is set before the event and cannot be changed: entityType');
        $event->set('entityType', 'user');
    }

    private static function event(): Bridge\Source\Event\CollectEntityPropsEvent
    {
        return new Bridge\Source\Event\CollectEntityPropsEvent(
            Bridge\Node\DrupalEntityNode::fromStored(Id\NodeId::of('drupal:entity:node:1'), Props\NodeProps::of()),
            ['type' => 'node', 'entityType' => 'node'],
        );
    }
}
