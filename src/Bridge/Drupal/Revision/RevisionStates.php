<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;

/**
 * A set of revision states, in the order of RevisionState.
 *
 * For example, the states of the revisions that contain a reference, or the
 * states that a graph records.
 *
 * @implements \IteratorAggregate<int, RevisionState>
 */
final readonly class RevisionStates implements \IteratorAggregate, \Countable
{
    /**
     * The bits of every state.
     */
    private const EVERY_STATE = 0b111;

    /**
     * @param int<0, self::EVERY_STATE> $bits
     *   the bit of each state of the set (RevisionState::bit())
     * @param list<RevisionState> $states
     *   each state once, in the order of RevisionState::cases()
     */
    private function __construct(
        private int $bits,
        private array $states,
    ) {
    }

    /**
     * Makes a set of these states.
     */
    public static function of(RevisionState ...$states): self
    {
        $bits = 0;
        foreach ($states as $state) {
            $bits |= $state->bit();
        }

        return self::fromBits($bits);
    }

    /**
     * Makes a set of every possible state.
     */
    public static function all(): self
    {
        return self::of(...RevisionState::cases());
    }

    /**
     * Makes an empty set.
     */
    public static function none(): self
    {
        return self::of();
    }

    /**
     * Makes a set from the values of the states, skipping unknown values.
     *
     * @param iterable<mixed> $values
     *   such as `['past', 'current']`
     */
    public static function fromValues(iterable $values): self
    {
        $states = [];
        foreach ($values as $value) {
            $state = is_string($value) ? RevisionState::tryFrom($value) : null;
            if (null !== $state) {
                $states[] = $state;
            }
        }

        return self::of(...$states);
    }

    /**
     * Makes the set of states of an edge.
     *
     * The states are read from the edge props `past`, `current` and `future`.
     * A prop that is missing or not true means the edge is not in that state.
     * An edge with none of these props, such as an edge from another source,
     * is current.
     */
    public static function fromEdge(Props\PropsInterface $props): self
    {
        $bits = 0;
        $hasProp = false;
        foreach (RevisionState::cases() as $state) {
            $value = $props->get($state->prop());
            $hasProp = $hasProp || null !== $value;
            if (true === $value) {
                $bits |= $state->bit();
            }
        }

        return $hasProp ? self::fromBits($bits) : self::of(RevisionState::Current);
    }

    /**
     * Makes a set from bits, one bit per state (bits()). Other bits are
     * skipped.
     *
     * Each set is made once and then shared. A load makes a set for every
     * reference, and there are only eight different sets.
     */
    public static function fromBits(int $bits): self
    {
        /** @var array<int, self> $sets */
        static $sets = [];
        $bits &= self::EVERY_STATE;

        return $sets[$bits] ??= new self(
            bits: $bits,
            states: array_filter(RevisionState::cases(), static fn (RevisionState $state): bool => 0 !== ($bits & $state->bit())) |> array_values(...),
        );
    }

    /**
     * Gets the set as bits, one bit per state (RevisionState::bit()), to store
     * the set in one integer column.
     */
    public function bits(): int
    {
        return $this->bits;
    }

    /**
     * Gets the edge conditions that match an edge in any of these states.
     *
     * A filter matches an edge that meets every condition, so one list of
     * conditions cannot match an edge in one state or another. Each list
     * returned is an alternative. An edge is in one of these states when the
     * edge meets every condition of at least one alternative:
     *
     * - Past is `past = true`.
     * - Current is `current != false`. An edge without the prop, such as an
     *   edge from another source, also matches.
     * - Future is `future = true`.
     *
     * The set of every state has one alternative without conditions, which
     * matches every edge. The empty set has no alternative.
     *
     * @return list<list<Filter\Condition>>
     */
    public function edgeAlternatives(): array
    {
        if (self::EVERY_STATE === $this->bits) {
            return [[]];
        }

        return array_map(static fn (RevisionState $state): array => [match ($state) {
            RevisionState::Current => Filter\Condition::ne($state->prop(), false),
            RevisionState::Past, RevisionState::Future => $state->condition(),
        }], $this->states);
    }

    public function has(RevisionState $state): bool
    {
        return 0 !== ($this->bits & $state->bit());
    }

    public function isEmpty(): bool
    {
        return 0 === $this->bits;
    }

    /**
     * Makes the set of the states in this set or the other.
     */
    #[\NoDiscard]
    public function with(self $other): self
    {
        return self::fromBits($this->bits | $other->bits);
    }

    /**
     * Makes the set of the states in both this set and the other.
     */
    #[\NoDiscard]
    public function intersect(self $other): self
    {
        return self::fromBits($this->bits & $other->bits);
    }

    /**
     * Gets the value of each state.
     *
     * @return list<string>
     */
    public function values(): array
    {
        return array_map(static fn (RevisionState $state): string => $state->value, $this->states);
    }

    /**
     * @return \ArrayIterator<int, RevisionState>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->states);
    }

    public function count(): int
    {
        return count($this->states);
    }
}
