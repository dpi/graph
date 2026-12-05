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
use Dpi\Graph\Filter;
use Dpi\Graph\Id;

/**
 * The default implementation.
 */
final readonly class EdgeCriteria implements EdgeIdCriteriaInterface, EdgeEndsCriteriaInterface, ConditionCriteriaInterface, TextCriteriaInterface, PagedCriteriaInterface
{
    /**
     * @param array<string, bool|int|float|string> $props
     * @param list<Edge\Edge>|null $ids
     * @param list<Id\NodeId>|null $from
     * @param list<Id\NodeId>|null $to
     * @param list<Filter\Condition> $conditions
     * @param list<Filter\TextMatch> $text
     * @param positive-int|null $limit
     * @param int<0, max>|null $offset
     *   null for no order and no paging
     */
    public function __construct(
        public array $props = [],
        public ?array $ids = null,
        public ?array $from = null,
        public ?array $to = null,
        public array $conditions = [],
        public array $text = [],
        public ?int $limit = null,
        public ?int $offset = null,
    ) {
    }
}
