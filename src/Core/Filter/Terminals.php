<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

/**
 * The nodes where reachable() stops.
 *
 * A node is a terminal when the node passes
 * every condition of at least one group. With passingOnly(), a node that
 * matches no pass is also a terminal.
 */
final class Terminals
{
    /**
     * @var list<non-empty-list<Condition>>
     *   the groups; an empty list means the groups make no node a terminal
     */
    public readonly array $groups;

    /**
     * @var list<non-empty-list<Condition>>|null
     *   the condition groups for the nodes a search can pass through (empty
     *   list: none); null when passingOnly() was not called
     */
    public private(set) ?array $passes = null;

    /**
     * Creates terminals with one group: a node is a terminal when the node
     * passes every condition in $conditions. With no conditions, no node is a
     * terminal.
     */
    public function __construct(Condition ...$conditions)
    {
        $this->groups = [] === $conditions ? [] : [array_values($conditions)];
    }

    /**
     * Creates terminals with several groups: a node is a terminal when the node
     * passes every condition of at least one group (for example,
     * `kind != embedded`, or `type in [front]`).
     *
     * @param list<Condition> ...$groups
     *
     * @throws \InvalidArgumentException
     *   when a group is empty
     */
    public static function anyOf(array ...$groups): self
    {
        $nonEmpty = [];
        foreach ($groups as $group) {
            if ([] === $group) {
                throw new \InvalidArgumentException('A group of terminals needs a condition');
            }
            $nonEmpty[] = $group;
        }

        return clone(new self(), ['groups' => $nonEmpty]);
    }

    /**
     * Creates terminals with one group per selector: a node is a terminal when
     * any selector in $selectors matches the node. With no selectors, no node
     * is a terminal.
     */
    public static function ofSelectors(Selector ...$selectors): self
    {
        return self::anyOf(...array_map(static fn (Selector $selector): array => $selector->conditions(), array_values($selectors)));
    }

    /**
     * Returns a copy where every node is a terminal, unless a selector in
     * $selectors matches the node.
     */
    #[\NoDiscard]
    public function passingOnly(Selector ...$selectors): self
    {
        return clone($this, ['passes' => array_map(static fn (Selector $selector): array => $selector->conditions(), array_values($selectors))]);
    }

    public function isEmpty(): bool
    {
        return [] === $this->groups && null === $this->passes;
    }

    /**
     * Whether a node with $props is a terminal: $props pass every condition of
     * at least one group, or there are passes and $props match no pass. False
     * when there are no groups and no passes.
     *
     * @param array<string,mixed> $props
     */
    public function matches(array $props): bool
    {
        return self::any($this->groups, $props) || (null !== $this->passes && !self::any($this->passes, $props));
    }

    /**
     * All conditions from all groups and passes. A search reads the properties
     * in these conditions to test a node.
     *
     * @return list<Condition>
     */
    public function conditions(): array
    {
        return array_merge(...$this->groups, ...$this->passes ?? []);
    }

    /**
     * Whether $props pass every condition of at least one group in $groups.
     *
     * @param list<non-empty-list<Condition>> $groups
     * @param array<string,mixed> $props
     */
    private static function any(array $groups, array $props): bool
    {
        foreach ($groups as $group) {
            if (Condition::all($group, $props)) {
                return true;
            }
        }

        return false;
    }
}
