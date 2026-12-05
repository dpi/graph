<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

/**
 * Returns results in a fixed order, starting at an offset.
 * Nodes are sorted by id, and edges by start node, then end node (byte order).
 * The CriteriaInterface limit sets the page size.
 */
interface PagedCriteriaInterface extends CriteriaInterface
{
    /**
     * The number of matching results to skip (0 for the first page). Null means
     * no order and no paging.
     */
    public ?int $offset { get; }
}
