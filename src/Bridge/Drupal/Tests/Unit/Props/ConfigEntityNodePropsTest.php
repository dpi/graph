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

#[CoversClass(Bridge\Props\ConfigEntityNodeProps::class)]
final class ConfigEntityNodePropsTest extends TestCase
{
    /**
     * A config entity node.
     */
    public function testOf(): void
    {
        $props = Bridge\Props\ConfigEntityNodeProps::of(['type' => 'menu', 'kind' => 'entity', 'entityType' => 'menu', 'entityId' => 'main', 'uuid' => 'abc', 'present' => true, 'label' => 'Main navigation']);

        self::assertSame(Bridge\Entity\EntityId::of('menu', 'main'), $props->entity);
        self::assertSame('abc', $props->uuid);
        self::assertSame(Bridge\Node\EntityKind::Entity, $props->kind);
        self::assertTrue($props->present);
        self::assertSame('Main navigation', $props->label);
    }
}
