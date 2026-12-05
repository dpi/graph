<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Query;

use Dpi\Graph\Filter;

/**
 * The property tests of node or edge criteria, for any criteria class.
 *
 * - Each exact property value becomes a Condition::eq().
 * - A feature the criteria class does not implement adds nothing. For example, criteria that implement only
 *   NodeCriteriaInterface give only the props conditions, and no text matches.
 */
final readonly class PropTests
{
    /**
     * @param list<Filter\Condition> $conditions
     * @param list<Filter\TextMatch> $text
     */
    private function __construct(
        public array $conditions,
        public array $text,
    ) {
    }

    /**
     * @throws \InvalidArgumentException
     *   on an invalid property name
     */
    public static function of(?Filter\Criteria\CriteriaInterface $criteria): self
    {
        if (null === $criteria) {
            return new self(
                conditions: [],
                text: [],
            );
        }

        $conditions = [];
        foreach ($criteria->props as $prop => $value) {
            $conditions[] = Filter\Condition::eq($prop, $value);
        }
        if ($criteria instanceof Filter\Criteria\ConditionCriteriaInterface) {
            array_push($conditions, ...$criteria->conditions);
        }

        return new self(
            conditions: $conditions,
            text: $criteria instanceof Filter\Criteria\TextCriteriaInterface ? $criteria->text : [],
        );
    }

    public function any(): bool
    {
        return [] !== $this->conditions || [] !== $this->text;
    }

    /**
     * Whether $props pass every condition and text match.
     *
     * @param array<string,mixed> $props
     */
    public function matches(array $props): bool
    {
        if (!Filter\Condition::all($this->conditions, $props)) {
            return false;
        }
        foreach ($this->text as $match) {
            if (!$match->matches($props[$match->prop] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reads and checks the criteria limit and offset.
     *
     * @return array{0: positive-int|null, 1: int<0, max>|null}
     *   the limit, and the offset (null for no order)
     *
     * @throws \InvalidArgumentException
     *   on a limit under 1, or an offset under 0
     */
    public static function page(?Filter\Criteria\CriteriaInterface $criteria): array
    {
        $limit = $criteria?->limit;
        if (null !== $limit && $limit < 1) {
            throw new \InvalidArgumentException("A limit is at least 1, not {$limit}");
        }
        $offset = $criteria instanceof Filter\Criteria\PagedCriteriaInterface ? $criteria->offset : null;
        if (null !== $offset && $offset < 0) {
            throw new \InvalidArgumentException("An offset is at least 0, not {$offset}");
        }

        return [$limit, $offset];
    }
}
