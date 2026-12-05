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

/**
 * Selects the nodes or edges that pass every Condition in $conditions.
 */
interface ConditionCriteriaInterface extends CriteriaInterface
{
    /**
     * @var list<Filter\Condition>
     */
    public array $conditions { get; }
}
