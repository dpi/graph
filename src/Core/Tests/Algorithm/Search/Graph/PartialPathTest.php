<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Algorithm\Search\Graph;

use Dpi\Graph\Algorithm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Algorithm\Search\Graph\PartialPath::class)]
final class PartialPathTest extends TestCase
{
    public function testState(): void
    {
        $path = new Algorithm\Search\Graph\PartialPath(
            weight: 2.5,
            seq: 7,
            cost: 1.5,
            at: 3,
            nodes: [0, 3],
            visited: [0 => true, 3 => true],
        );

        self::assertSame(2.5, $path->weight);
        self::assertSame(7, $path->seq);
        self::assertSame(1.5, $path->cost);
        self::assertSame(3, $path->at);
        self::assertSame([0, 3], $path->nodes);
        self::assertSame([0 => true, 3 => true], $path->visited);
    }
}
