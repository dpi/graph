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
use Dpi\Graph\Filter;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Source\Event\CollectFacetsEvent::class)]
final class CollectFacetsEventTest extends TestCase
{
    /**
     * The facets are kept in the order added, across listeners.
     */
    public function testAdd(): void
    {
        $event = new Bridge\Source\Event\CollectFacetsEvent();
        self::assertTrue($event->facets()->isEmpty());

        $event->add(self::facet('url', 'URLs'), self::facet('front', 'Front page'));
        $event->add(self::facet('remote', 'Remote'));

        self::assertSame(
            ['URLs', 'Front page', 'Remote'],
            array_map(static fn (Source\Facet\Facet $facet): string => $facet->label(), $event->facets()->toArray()),
        );
    }

    private static function facet(string $type, string $label): Source\Facet\Facet
    {
        return new Source\Facet\Facet(
            selector: Filter\Selector::ofProps(['type' => $type]),
            label: $label,
            children: new Source\Facet\Facets(),
        );
    }
}
