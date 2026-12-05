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
use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * The default implementation.
 *
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 *
 * @implements NodeIdCriteriaInterface<T>
 * @implements EdgeExistsCriteriaInterface<T>
 */
final readonly class NodeCriteria implements NodeIdCriteriaInterface, ConditionCriteriaInterface, TextCriteriaInterface, PagedCriteriaInterface, EdgeExistsCriteriaInterface
{
    /**
     * @param array<string, bool|int|float|string> $props
     * @param list<Id\NodeId>|null $ids
     * @param list<Filter\Condition> $conditions
     * @param list<Filter\TextMatch> $text
     * @param positive-int|null $limit
     * @param int<0, max>|null $offset
     *   null for no order and no paging
     * @param list<Filter\EdgeExists> $edges
     * @param class-string<T>|null $class
     *   the required node class, or null for any class
     *   (NodeCriteriaInterface::$class)
     */
    public function __construct(
        public array $props = [],
        public ?array $ids = null,
        public array $conditions = [],
        public array $text = [],
        public ?int $limit = null,
        public ?int $offset = null,
        public array $edges = [],
        public ?string $class = null,
    ) {
    }
}
