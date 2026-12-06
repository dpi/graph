<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

/**
 * A Gremlin predicate (P), used by has(), is() and where().
 */
final readonly class P
{
    /**
     * @param list<mixed> $values
     */
    private function __construct(
        public string $name,
        public array $values,
    ) {
    }

    /**
     * @param list<mixed> $values
     */
    public static function within(array $values): self
    {
        return new self('within', $values);
    }

    /**
     * @param string|list<mixed> $values the values, or a side effect's key
     */
    public static function without(string|array $values): self
    {
        return new self('without', is_string($values) ? [$values] : $values);
    }

    /**
     * A comparison: eq, lt, lte, gt or gte.
     */
    public static function compare(string $name, mixed $value): self
    {
        return new self($name, [$value]);
    }

    public static function neq(mixed $value): self
    {
        return new self('neq', [$value]);
    }
}
