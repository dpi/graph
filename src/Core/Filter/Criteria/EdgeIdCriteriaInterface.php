<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Edge;

/**
 * Selects the edges with the ids in $ids. Each id is a node pair (Edge). Ids
 * without an edge are skipped.
 */
interface EdgeIdCriteriaInterface extends EdgeCriteriaInterface
{
    /**
     * @var list<Edge\Edge>|null
     *   null for any id
     */
    public ?array $ids { get; }
}
