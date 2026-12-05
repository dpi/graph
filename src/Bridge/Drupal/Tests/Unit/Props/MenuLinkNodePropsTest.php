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

#[CoversClass(Bridge\Props\MenuLinkNodeProps::class)]
final class MenuLinkNodePropsTest extends TestCase
{
    /**
     * A node that is neither an entity nor listed by bundle on the Graph tab
     * has no bundle.
     *
     * The value that was the bundle is a separate property.
     */
    public function testNoBundle(): void
    {
        $link = Bridge\Node\MenuLinkNode::props(['id' => 'user.page', 'menu_name' => 'account', 'provider' => 'user', 'title' => 'My account']);
        self::assertSame(['type' => 'menu_link', 'kind' => 'entity', 'pluginId' => 'user.page', 'menu' => 'account', 'provider' => 'user', 'label' => 'My account'], $link->toArray());
        self::assertSame('user', $link->provider);
        self::assertSame('account', $link->menu);
    }
}
