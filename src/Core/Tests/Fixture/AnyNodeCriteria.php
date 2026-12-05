<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * A custom test criteria class, not NodeCriteria: adapters read any class with
 * the criteria interfaces.
 */
final readonly class AnyNodeCriteria implements Filter\Criteria\NodeIdCriteriaInterface, Filter\Criteria\ConditionCriteriaInterface, Filter\Criteria\TextCriteriaInterface, Filter\Criteria\PagedCriteriaInterface
{
    /**
     * @param array<string, bool|int|float|string> $props
     * @param list<Id\NodeId>|null $ids
     * @param list<Filter\Condition> $conditions
     * @param list<Filter\TextMatch> $text
     * @param positive-int|null $limit
     * @param int<0, max>|null $offset
     * @param class-string<Node\NodeInterface>|null $class
     */
    public function __construct(
        public array $props = [],
        public ?array $ids = null,
        public array $conditions = [],
        public array $text = [],
        public ?int $limit = null,
        public ?int $offset = null,
        public ?string $class = null,
    ) {
    }
}
