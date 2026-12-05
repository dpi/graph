<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Id;

/**
 * Selects the edges that start at a $from node, end at a $to node, or both.
 */
interface EdgeEndsCriteriaInterface extends EdgeCriteriaInterface
{
    /**
     * @var list<Id\NodeId>|null
     *   the allowed start nodes; null for any node
     */
    public ?array $from { get; }

    /**
     * @var list<Id\NodeId>|null
     *   the allowed end nodes; null for any node
     */
    public ?array $to { get; }
}
