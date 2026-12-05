<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;

/**
 * A custom test criteria class, not EdgeCriteria: adapters read any class with
 * the criteria interfaces.
 */
final readonly class AnyEdgeCriteria implements Filter\Criteria\EdgeIdCriteriaInterface, Filter\Criteria\EdgeEndsCriteriaInterface, Filter\Criteria\ConditionCriteriaInterface, Filter\Criteria\TextCriteriaInterface, Filter\Criteria\PagedCriteriaInterface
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
