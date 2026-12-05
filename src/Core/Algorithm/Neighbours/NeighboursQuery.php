<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Neighbours;

use Dpi\Graph\Id;
use Dpi\Graph\Traversal;

/**
 * The edges from (or to) the nodes $ids.
 */
final readonly class NeighboursQuery
{
    /**
     * @var list<Id\NodeId>
     */
    public array $ids;

    /**
     * @param Id\NodeId|iterable<Id\NodeId> $ids
     */
    public function __construct(
        Id\NodeId|iterable $ids,
        public Traversal\Direction $direction = Traversal\Direction::Out,
    ) {
        $this->ids = $ids instanceof Id\NodeId ? [$ids] : iterator_to_array($ids, false);
    }
}
