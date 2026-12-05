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

#[CoversClass(Algorithm\Search\Graph\PartialPathHeap::class)]
final class PartialPathHeapTest extends TestCase
{
    public function testOrder(): void
    {
        $heap = new Algorithm\Search\Graph\PartialPathHeap();
        $heap->insert(self::path(3.0, 0));
        $heap->insert(self::path(1.0, 1));
        $heap->insert(self::path(2.0, 2));

        self::assertSame([1.0, 2.0, 3.0], self::drain($heap, 'weight'));
    }

    public function testEqualWeight(): void
    {
        $heap = new Algorithm\Search\Graph\PartialPathHeap();
        $heap->insert(self::path(1.0, 2));
        $heap->insert(self::path(1.0, 0));
        $heap->insert(self::path(0.5, 3));
        $heap->insert(self::path(1.0, 1));

        self::assertSame([3, 0, 1, 2], self::drain($heap, 'seq'));
    }

    public function testCostIgnored(): void
    {
        $heap = new Algorithm\Search\Graph\PartialPathHeap();
        $heap->insert(new Algorithm\Search\Graph\PartialPath(1.0, 0, 9.0, 0, [0], [0 => true]));
        $heap->insert(new Algorithm\Search\Graph\PartialPath(1.0, 1, 0.0, 0, [0], [0 => true]));

        self::assertSame([0, 1], self::drain($heap, 'seq'));
    }

    private static function path(float $weight, int $seq): Algorithm\Search\Graph\PartialPath
    {
        return new Algorithm\Search\Graph\PartialPath($weight, $seq, 0.0, 0, [0], [0 => true]);
    }

    /**
     * @param 'weight'|'seq' $field
     *
     * @return list<float|int>
     */
    private static function drain(Algorithm\Search\Graph\PartialPathHeap $heap, string $field): array
    {
        $values = [];
        while (!$heap->isEmpty()) {
            $values[] = $heap->extract()->{$field};
        }

        return $values;
    }
}
