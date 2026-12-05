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

#[CoversClass(Bridge\Source\Event\EntityTypeLoadingEvent::class)]
final class EntityTypeLoadingEventTest extends TestCase
{
    /**
     * A node is added as the node origin, or as derived from another origin.
     */
    public function testAddNode(): void
    {
        $load = new Bridge\Source\Load\EntityGraphLoad(['en'], null);
        $event = new Bridge\Source\Event\EntityTypeLoadingEvent($load, 'node');
        $origin = new Bridge\Node\VerbatimLinkNode('https://www.example.com/');
        $derived = new Bridge\Node\VerbatimLinkNode('https://www.example.com/about');

        $event->addNode($origin, $origin->props());
        $event->addNode($derived, $derived->props(), $origin->id());

        self::assertSame('node', $event->entityTypeId);
        $manifests = $load->takeManifests();
        self::assertCount(1, $manifests);
        $manifest = $manifests->get($origin->id());
        self::assertNotNull($manifest?->node($origin->id()));
        self::assertNotNull($manifest->node($derived->id()));
    }
}
