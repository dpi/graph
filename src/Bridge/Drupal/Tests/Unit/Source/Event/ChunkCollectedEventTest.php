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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Event\ChunkCollectedEvent::class)]
final class ChunkCollectedEventTest extends TestCase
{
    public function testConstruct(): void
    {
        $load = new Bridge\Source\Load\EntityGraphLoad(['en'], null);
        $event = new Bridge\Source\Event\ChunkCollectedEvent($load, 'node');

        self::assertSame($load, $event->load);
        self::assertSame('node', $event->entityTypeId);
    }
}
