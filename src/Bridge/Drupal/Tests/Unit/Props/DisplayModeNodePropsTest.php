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

#[CoversClass(Bridge\Props\DisplayModeNodeProps::class)]
final class DisplayModeNodePropsTest extends TestCase
{
    /**
     * A node that is neither an entity nor listed by bundle on the Graph tab
     * has no bundle.
     *
     * The value that was the bundle is a separate property.
     */
    public function testNoBundle(): void
    {
        $mode = Bridge\Node\DisplayModeNode::of(Bridge\Entity\DisplayContext::Form, 'node', 'default')->props();
        self::assertSame(Bridge\Entity\DisplayContext::Form, $mode->context);
        self::assertSame('node', $mode->targetEntityType);
        self::assertSame('default', $mode->mode);
        self::assertArrayNotHasKey('bundle', $mode->toArray());
    }
}
