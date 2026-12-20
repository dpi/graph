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
 * For example, the states of one revision: the default revision is default
 * and latest when the entity has no forward revision. Or the states that a
 * graph records.
 *
 * @implements \IteratorAggregate<int, RevisionState>
 */
final readonly class RevisionStates implements \IteratorAggregate, \Countable
{
    /**
     * @param list<RevisionState> $states
     *   each state once, in the order of RevisionState::cases()
     */
    private function __construct(
        private array $states,
    ) {
    }

    /**
     * Makes a set of these states.
     */
    public static function of(RevisionState ...$states): self
    {
        return new self(states: array_filter(RevisionState::cases(), static fn (RevisionState $state): bool => in_array($state, $states, true)) |> array_values(...));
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
     *   such as `['past', 'default']`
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
     * Makes the set of states of an edge, counting each revision once.
     *
     * The states are read from the edge props `past`, `default`, `latest` and
     * `forward`. A prop that is missing or not true means the edge is not in
     * that state. An edge that is `default` and `latest` without `forward` is
     * in one revision, which is both the default and the latest revision. The
     * set then has default only. An edge with none of these props, such as an
     * edge from another source, is default.
     */
    public static function fromEdge(Props\PropsInterface $props): self
    {
        if (array_all(RevisionState::cases(), static fn (RevisionState $state): bool => null === $props->get($state->prop()))) {
            return self::of(RevisionState::Default);
        }
        $states = self::of(...array_filter(RevisionState::cases(), static fn (RevisionState $state): bool => true === $props->get($state->prop())));

        return $states->has(RevisionState::Default) && true !== $props->get('forward')
            ? self::of(...array_filter($states->states, static fn (RevisionState $state): bool => RevisionState::Latest !== $state))
            : $states;
    }

    /**
     * Makes a set from bits, one bit per state (bits()). Other bits are
     * skipped.
     */
    public static function fromBits(int $bits): self
    {
        return self::of(...array_filter(RevisionState::cases(), static fn (RevisionState $state): bool => 0 !== ($bits & $state->bit())));
    }

    /**
     * Gets the set as bits, one bit per state (RevisionState::bit()), to store
     * the set in one integer column.
     */
    public function bits(): int
    {
        $bits = 0;
        foreach ($this->states as $state) {
            $bits |= $state->bit();
        }

        return $bits;
    }

    /**
     * Gets the edge conditions that match an edge in any of these states.
     *
     * A filter matches an edge that meets every condition, so one list of
     * conditions cannot match an edge in one state or another. Each list
     * returned is an alternative. An edge is in one of these states when the
     * edge meets every condition of at least one alternative. The alternatives
     * read the states of an edge as fromEdge() does:
     *
     * - Past is `past = true`.
     * - Default is `default != false`. An edge without the prop, such as an
     *   edge from another source, also matches.
     * - Latest is `forward = true`.
     *
     * The set of every state has one alternative without conditions, which
     * matches every edge. The empty set has no alternative.
     *
     * @return list<list<Filter\Condition>>
     */
    public function edgeAlternatives(): array
    {
        if (count(RevisionState::cases()) === count($this->states)) {
            return [[]];
        }

        return array_map(static fn (RevisionState $state): array => [match ($state) {
            RevisionState::Past => Filter\Condition::eq(RevisionState::Past->prop(), true),
            RevisionState::Default => Filter\Condition::ne(RevisionState::Default->prop(), false),
            RevisionState::Latest => Filter\Condition::eq('forward', true),
        }], $this->states);
    }

    public function has(RevisionState $state): bool
    {
        return in_array($state, $this->states, true);
    }

    public function isEmpty(): bool
    {
        return [] === $this->states;
    }

    /**
     * Makes the set of the states in this set or the other.
     */
    #[\NoDiscard]
    public function with(self $other): self
    {
        return self::of(...$this->states, ...$other->states);
    }

    /**
     * Makes the set of the states in both this set and the other.
     */
    #[\NoDiscard]
    public function intersect(self $other): self
    {
        return self::of(...array_filter($this->states, $other->has(...)));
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
