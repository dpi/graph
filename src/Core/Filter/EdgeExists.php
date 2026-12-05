<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

use Dpi\Graph\Traversal;

/**
 * A test on the edges of a node,.
 *
 * With no Conditions, any edge counts.
 */
final readonly class EdgeExists
{
    /**
     * @param list<Condition> $conditions
     */
    private function __construct(
        public Traversal\Direction $direction,
        public bool $exists,
        public array $conditions,
    ) {
    }

    /**
     * Passes a node with an incoming edge that passes $conditions.
     *
     * @param iterable<Condition> $conditions
     */
    public static function in(iterable $conditions = []): self
    {
        return new self(
            direction: Traversal\Direction::In,
            exists: true,
            conditions: iterator_to_array($conditions, false),
        );
    }

    /**
     * Passes a node with an outgoing edge that passes $conditions.
     *
     * @param iterable<Condition> $conditions
     */
    public static function out(iterable $conditions = []): self
    {
        return new self(
            direction: Traversal\Direction::Out,
            exists: true,
            conditions: iterator_to_array($conditions, false),
        );
    }

    /**
     * Passes a node with no incoming edge that passes $conditions.
     *
     * @param iterable<Condition> $conditions
     */
    public static function noneIn(iterable $conditions = []): self
    {
        return new self(
            direction: Traversal\Direction::In,
            exists: false,
            conditions: iterator_to_array($conditions, false),
        );
    }

    /**
     * Passes a node with no outgoing edge that passes $conditions.
     *
     * @param iterable<Condition> $conditions
     */
    public static function noneOut(iterable $conditions = []): self
    {
        return new self(
            direction: Traversal\Direction::Out,
            exists: false,
            conditions: iterator_to_array($conditions, false),
        );
    }
}
