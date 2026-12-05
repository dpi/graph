<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Adapter;

use Dpi\Graph\Adapter;
use PHPUnit\Framework\TestCase;

final class GraphCountsTest extends TestCase
{
    /**
     * Each count runs on first read, and only once.
     */
    public function testLazyCount(): void
    {
        $asked = [];
        $counts = Adapter\GraphCounts::lazy(
            static function () use (&$asked): int {
                $asked[] = 'nodes';

                return 3;
            },
            static function () use (&$asked): int {
                $asked[] = 'edges';

                return 5;
            },
        );
        self::assertSame([], $asked);

        self::assertSame(5, $counts->edges());
        self::assertSame(['edges'], $asked);
        self::assertSame([5, 3, 3], [$counts->edges(), $counts->nodes(), $counts->nodes()]);
        self::assertSame(['edges', 'nodes'], $asked);
    }

    /**
     * A failed count is not kept: the next read counts again.
     */
    public function testFailedCount(): void
    {
        $tries = 0;
        $counts = Adapter\GraphCounts::lazy(
            static function () use (&$tries): int {
                if (1 === ++$tries) {
                    throw new \RuntimeException('down');
                }

                return 7;
            },
            static fn (): int => 0,
        );

        try {
            $counts->nodes();
            self::fail('The first count did not fail');
        } catch (\RuntimeException) {
        }
        self::assertSame(7, $counts->nodes());
        self::assertSame(2, $tries);
    }

    public function testKnown(): void
    {
        $counts = Adapter\GraphCounts::of(2, 1);

        self::assertSame([2, 1], [$counts->nodes(), $counts->edges()]);
    }
}
