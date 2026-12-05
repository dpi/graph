<?php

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
