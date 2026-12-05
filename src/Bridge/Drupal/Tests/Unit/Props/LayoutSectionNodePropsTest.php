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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Props\LayoutSectionNodeProps::class)]
final class LayoutSectionNodePropsTest extends TestCase
{
    /**
     * A layout section.
     */
    public function testOf(): void
    {
        $props = Bridge\Props\LayoutSectionNodeProps::of(['type' => 'layout_section', 'kind' => Bridge\Node\EntityKind::Embedded->value, 'bundle' => 'layout_onecol', 'hostEntityType' => 'node', 'hostEntityId' => '12', 'delta' => 1]);

        self::assertSame('layout_onecol', $props->bundle, 'The bundle is the layout');
        self::assertSame(Bridge\Entity\EntityId::of('node', 12), $props->host);
        self::assertSame(1, $props->delta);
        self::assertSame(Bridge\Node\EntityKind::Embedded, $props->kind);
    }
}
