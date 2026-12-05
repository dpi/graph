<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A search for the $limit cheapest paths from $from to $to, by the sum of the
 * edge property $weightProp. The limit is kept within 1..MAX_LIMIT and the hops
 * within 1..MAX_HOPS. An empty filter becomes null.
 */
final readonly class CheapestPathsQuery
{
    public const MAX_HOPS = 12;
    public const MAX_LIMIT = 100;

    /**
     * @var int<1, self::MAX_LIMIT>
     */
    public int $limit;

    /**
     * @var int<1, self::MAX_HOPS>
     */
    public int $maxHops;

    public ?Filter\PathFilter $filter;

    /**
     * @throws \InvalidArgumentException
     *   when $weightProp is not a valid property name
     */
    public function __construct(
        public Id\NodeId $from,
        public Id\NodeId $to,
        public string $weightProp,
        public ?CostCap $costCap = null,
        int $limit = 3,
        int $maxHops = self::MAX_HOPS,
        ?Filter\PathFilter $filter = null,
    ) {
        Props\Props::assertKey($weightProp);
        $this->limit = max(1, min($limit, self::MAX_LIMIT));
        $this->maxHops = max(1, min($maxHops, self::MAX_HOPS));
        $this->filter = null === $filter || $filter->isEmpty() ? null : $filter;
    }
}
