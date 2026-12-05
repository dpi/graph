<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Source;

use Dpi\Graph\Source;
use PHPUnit\Framework\TestCase;

final class AsGraphSourceTest extends TestCase
{
    public function testName(): void
    {
        self::assertSame('demo', Source\AsGraphSource::nameOf(Source\DemoData::class));
        self::assertSame('demo', Source\AsGraphSource::nameOf(new Source\DemoData()));
    }

    public function testNoAttribute(): void
    {
        $source = new class implements Source\GraphSourceInterface {
            public function nodeCount(): int
            {
                return 0;
            }

            public function edgeCount(): int
            {
                return 0;
            }

            public function nodes(): iterable
            {
                yield from [];
            }

            public function edges(): iterable
            {
                yield from [];
            }

            public function paths(): iterable
            {
                yield from [];
            }

            public function pairs(int $count, int $hops): array
            {
                return [];
            }
        };

        $this->expectException(\LogicException::class);
        Source\AsGraphSource::nameOf($source);
    }
}
