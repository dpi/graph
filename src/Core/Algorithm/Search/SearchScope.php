<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search;

use Dpi\Graph\Filter;
use Dpi\Graph\Traversal;

/**
 * Everything a search needs from the graph: the edge weight and cost, the
 * filter, the edge direction, and the terminals. All of these are applied when
 * the graph is read, so the search sees only the nodes and edges it can use.
 */
final readonly class SearchScope
{
    public Filter\PathFilter $filter;

    public function __construct(
        public ?string $weightProp = null,
        public ?string $costProp = null,
        ?Filter\PathFilter $filter = null,
        public Traversal\Direction $direction = Traversal\Direction::Out,
        public Filter\Terminals $terminals = new Filter\Terminals(),
    ) {
        $this->filter = $filter ?? new Filter\PathFilter();
    }

    /**
     * Whether edges need edge properties, for the weight (or cost) or the
     * filter edge conditions. When false, edge properties are not read.
     */
    public function needsEdgeProps(): bool
    {
        return null !== $this->weightProp || [] !== $this->filter->edges;
    }

    /**
     * Whether nodes need node properties, for the filter node conditions or the
     * terminals.
     */
    public function needsNodeProps(): bool
    {
        return [] !== $this->filter->nodes || !$this->terminals->isEmpty();
    }

    /**
     * The edge properties the search reads: the weight, the cost, and the
     * filter properties.
     *
     * @return list<string>
     */
    public function edgeFields(): array
    {
        return self::unique([$this->weightProp, $this->costProp, ...self::props($this->filter->edges)]);
    }

    /**
     * The node properties the search reads: the filter and terminal properties.
     *
     * @return list<string>
     */
    public function nodeFields(): array
    {
        return self::unique(self::props([...$this->filter->nodes, ...$this->terminals->conditions()]));
    }

    /**
     * @param list<Filter\Condition> $conditions
     *
     * @return list<string>
     */
    private static function props(array $conditions): array
    {
        return array_map(static fn (Filter\Condition $c): string => $c->prop, $conditions);
    }

    /**
     * @param list<string|null> $props
     *
     * @return list<string>
     */
    private static function unique(array $props): array
    {
        return array_filter($props, static fn (?string $prop): bool => null !== $prop)
            |> array_unique(...)
            |> array_values(...);
    }
}
