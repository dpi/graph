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

#[CoversClass(Bridge\Props\ThemeRegionNodeProps::class)]
final class ThemeRegionNodePropsTest extends TestCase
{
    /**
     * A node that is neither an entity nor listed by bundle on the Graph tab
     * has no bundle.
     *
     * The value that was the bundle is a separate property.
     */
    public function testNoBundle(): void
    {
        $region = Bridge\Node\ThemeRegionNode::of('stark', 'footer')->props('Footer');
        self::assertSame(['type' => 'theme_region', 'kind' => 'entity', 'theme' => 'stark', 'region' => 'footer', 'label' => 'Footer'], $region->toArray());
    }
}
