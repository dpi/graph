<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Graph;

/**
 * A min-heap of partial paths, ordered by weight, then by insertion order.
 *
 * @internal
 *
 * @extends \SplHeap<PartialPath>
 */
final class PartialPathHeap extends \SplHeap
{
    /**
     * SplHeap puts the "largest" element on top, so the comparison is reversed
     * to put the cheapest path on top.
     */
    protected function compare(mixed $value1, mixed $value2): int
    {
        /** @var PartialPath $a */
        $a = $value1;
        /** @var PartialPath $b */
        $b = $value2;

        return [$b->weight, $b->seq] <=> [$a->weight, $a->seq];
    }
}
