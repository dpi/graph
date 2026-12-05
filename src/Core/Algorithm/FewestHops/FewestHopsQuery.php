<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\FewestHops;

use Dpi\Graph\Filter;
use Dpi\Graph\Id;

/**
 * A fewest-hops search from $from to $to. The hops are kept within 1..MAX_HOPS.
 * An empty filter becomes null.
 */
final readonly class FewestHopsQuery
{
    public const MAX_HOPS = 50;

    /**
     * @var int<1, self::MAX_HOPS>
     */
    public int $maxHops;

    public ?Filter\PathFilter $filter;

    public function __construct(
        public Id\NodeId $from,
        public Id\NodeId $to,
        int $maxHops = 10,
        ?Filter\PathFilter $filter = null,
    ) {
        $this->maxHops = max(1, min($maxHops, self::MAX_HOPS));
        $this->filter = null === $filter || $filter->isEmpty() ? null : $filter;
    }
}
