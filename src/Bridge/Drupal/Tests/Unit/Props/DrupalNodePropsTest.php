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
use Dpi\Graph\Props;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bridge\Props\DrupalNodeProps::class)]
final class DrupalNodePropsTest extends TestCase
{
    /**
     * A node read back is read as a Drupal node.
     */
    public function testReadBack(): void
    {
        $props = Bridge\Props\DrupalNodeProps::of(Props\NodeProps::of(['type' => 'url', 'bundle' => 'internal', 'label' => '/about']));

        self::assertSame('url', $props->type);
        self::assertSame('internal', $props->bundle);
        self::assertSame('/about', $props->label);
        self::assertNull(Bridge\Props\DrupalNodeProps::of([])->bundle);
    }
}
