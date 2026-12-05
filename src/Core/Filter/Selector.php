<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Filter;

use Dpi\Graph\Props;

/**
 * Selects nodes by property values.
 *
 * For example: `['type' => 'post', 'category' => 'news']`.
 *
 * A selector matches a node when every property matches (Condition::eq()).
 * A list of selectors matches a node when any selector in the list matches
 * (any(), Terminals::ofSelectors()).
 *
 * Values keep the original type, like in the stores: `['closed' => true]`
 * matches `closed` set to true, not `'1'`.
 */
final readonly class Selector
{
    /**
     * @param non-empty-list<Condition> $conditions
     *   one Condition::eq() per property
     */
    private function __construct(
        public Props\PropsInterface $props,
        private array $conditions,
    ) {
    }

    /**
     * @param Props\PropsInterface|array<mixed> $props
     *   property => required value
     *
     * @throws \InvalidArgumentException
     *   when there are no properties, a property name is not valid, or a value
     *   is not a scalar
     */
    public static function ofProps(Props\PropsInterface|array $props): self
    {
        $props = Props\Props::of($props);
        $conditions = [];
        foreach ($props as $prop => $value) {
            if (!\is_scalar($value)) {
                throw new \InvalidArgumentException("The value of '{$prop}' in a selector must be a scalar");
            }
            $conditions[] = Condition::eq($prop, $value);
        }
        if ([] === $conditions) {
            throw new \InvalidArgumentException('A selector needs a property');
        }

        return new self(
            props: $props,
            conditions: $conditions,
        );
    }

    /**
     * Whether any selector in $selectors matches $props. False when $selectors
     * is empty.
     *
     * @param iterable<self> $selectors
     * @param Props\PropsInterface|array<mixed> $props
     */
    public static function any(iterable $selectors, Props\PropsInterface|array $props): bool
    {
        $props = $props instanceof Props\PropsInterface ? $props : Props\Props::of($props);
        foreach ($selectors as $selector) {
            if ($selector->matches($props)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The selector as conditions: one Condition::eq() per property.
     *
     * @return non-empty-list<Condition>
     */
    public function conditions(): array
    {
        return $this->conditions;
    }

    /**
     * Whether the selector matches $props.
     *
     * @param Props\PropsInterface|array<mixed> $props
     */
    public function matches(Props\PropsInterface|array $props): bool
    {
        $props = $props instanceof Props\PropsInterface ? $props : Props\Props::of($props);
        foreach ($this->conditions as $condition) {
            if (!$condition->matches($props->get($condition->prop))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether both selectors have the same properties and values, in any order.
     */
    public function equals(self $other): bool
    {
        return $this->props->equals($other->props);
    }

    /**
     * A hash of the properties and values, in any order.
     *
     * Equal selectors (equals()) have the same key.
     */
    public function key(): string
    {
        return $this->props->hash();
    }
}
