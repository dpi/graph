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
use Dpi\Graph\Node;

/**
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 *
 * @extends NodeCriteriaInterface<T>
 */
interface NodeIdCriteriaInterface extends NodeCriteriaInterface
{
    /**
     * @var list<Id\NodeId>|null
     *   null for any id
     */
    public ?array $ids { get; }
}
