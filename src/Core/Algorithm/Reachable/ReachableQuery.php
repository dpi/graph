<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Reachable;

use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Traversal;

/**
 * A search for the nodes within $maxHops of $from. The hops are kept within
 * 1..MAX_HOPS. An empty filter becomes null.
 */
final readonly class ReachableQuery
{
    public const MAX_HOPS = 10;

    /**
     * @var int<1, self::MAX_HOPS>
     */
    public int $maxHops;

    public ?Filter\PathFilter $filter;

    public function __construct(
        public Id\NodeId $from,
        int $maxHops = 3,
        ?Filter\PathFilter $filter = null,
        public Traversal\Direction $direction = Traversal\Direction::Out,
        public Filter\Terminals $terminals = new Filter\Terminals(),
    ) {
        $this->maxHops = max(1, min($maxHops, self::MAX_HOPS));
        $this->filter = null === $filter || $filter->isEmpty() ? null : $filter;
    }
}
