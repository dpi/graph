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
 * The shared parts of node criteria (NodeCriteriaInterface) and edge criteria
 * (EdgeCriteriaInterface): exact property values, and a limit.
 *
 * Values compare like Condition::eq(): 1 equals 1.0, but 1 does not equal true or '1'.
 *
 * Other shared features are separate interfaces that extend this, e.g:
 * ConditionCriteriaInterface, TextCriteriaInterface, PagedCriteriaInterface.
 */
interface CriteriaInterface
{
    /**
     * @var array<string, bool|int|float|string>
     *   property => required value
     */
    public array $props { get; }

    /**
     * The maximum number of results, at least 1. Null returns every match.
     */
    public ?int $limit { get; }
}
