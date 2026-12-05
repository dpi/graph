<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Filter;
use Dpi\Graph\Node;

/**
 * Selects the nodes that pass every EdgeExists test in $edges.
 *
 * Each test checks whether the node has, or does not have, an edge in one
 * direction that passes Conditions (`noneIn([field = usage])`). Without these
 * criteria, a caller needs edges() and a set of ids.
 *
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 *
 * @extends NodeCriteriaInterface<T>
 */
interface EdgeExistsCriteriaInterface extends NodeCriteriaInterface
{
    /**
     * @var list<Filter\EdgeExists>
     */
    public array $edges { get; }
}
