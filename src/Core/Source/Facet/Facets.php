<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Facet;

use Dpi\Graph\Filter;
use Dpi\Graph\Props;

/**
 * An ordered list of Facet objects: the suggestions of a source
 * (FacetProviderInterface), the child facets of one facet, or the trail of
 * facets that match a node, broadest first (trail()).
 *
 * @implements \IteratorAggregate<int, Facet>
 */
final readonly class Facets implements \IteratorAggregate, \Countable
{
    /**
     * @var list<Facet>
     */
    private array $facets;

    public function __construct(Facet ...$facets)
    {
        $this->facets = array_values($facets);
    }

    /**
     * Builds a list of facets from single facets and lists of facets, in order.
     *
     * Each Facets list is flattened into the new list. For example, of($a,
     * new Facets($b, $c)) contains $a, $b and $c.
     */
    public static function of(Facet|self ...$facets): self
    {
        return new self()->with(...$facets);
    }

    /**
     * Returns these facets, then $facets.
     */
    #[\NoDiscard]
    public function with(Facet|self ...$facets): self
    {
        $with = $this->facets;
        foreach ($facets as $facet) {
            array_push($with, ...($facet instanceof self ? $facet->facets : [$facet]));
        }

        return new self(...$with);
    }

    /**
     * Merges facets with the same selector into one facet, because two sources
     * can suggest the same facet.
     *
     * The merged facet keeps the first label, and merges the child facets of
     * every copy, in order.
     */
    #[\NoDiscard]
    public function merged(): self
    {
        /** @var array<string, Facet> $merged */
        $merged = [];
        foreach ($this->facets as $facet) {
            $key = $facet->selector->key();
            $known = $merged[$key] ?? null;
            $merged[$key] = null === $known ? $facet : new Facet(
                selector: $known->selector,
                label: $known->label,
                pluralLabel: $known->pluralLabel,
                children: $known->children->with($facet->children),
            );
        }

        return new self(...array_map(
            static fn (Facet $facet): Facet => new Facet(
                selector: $facet->selector,
                label: $facet->label,
                pluralLabel: $facet->pluralLabel,
                children: $facet->children->merged(),
            ),
            array_values($merged),
        ));
    }

    /**
     * Sorts the facets by label, in natural, case-insensitive order.
     *
     * Child facets keep the original order.
     */
    #[\NoDiscard]
    public function sorted(): self
    {
        $facets = $this->facets;
        usort($facets, static fn (Facet $a, Facet $b): int => strnatcasecmp($a->label(), $b->label()));

        return new self(...$facets);
    }

    /**
     * The first facet that matches $props, or null when no facet matches.
     *
     * @param Props\PropsInterface|array<mixed> $props
     */
    public function matching(Props\PropsInterface|array $props): ?Facet
    {
        foreach ($this->facets as $facet) {
            if ($facet->selector->matches($props)) {
                return $facet;
            }
        }

        return null;
    }

    /**
     * The facets that match $props, broadest first: the first matching facet,
     * then the first matching child facet, and so on.
     *
     * @param Props\PropsInterface|array<mixed> $props
     */
    #[\NoDiscard]
    public function trail(Props\PropsInterface|array $props): self
    {
        $props = $props instanceof Props\PropsInterface ? $props : Props\Props::of($props);
        $trail = [];
        $facets = $this;
        while (null !== ($facet = $facets->matching($props))) {
            $trail[] = $facet;
            $facets = $facet->children;
        }

        return new self(...$trail);
    }

    /**
     * Finds the facet with exactly $selector.
     *
     * Returns all parent facets, then the found facet, like trail(). Returns an
     * empty list when no facet has the selector.
     */
    #[\NoDiscard]
    public function find(Filter\Selector $selector): self
    {
        $trail = $this->trail($selector->props)->facets;
        while ([] !== $trail && !array_last($trail)->selector->equals($selector)) {
            array_pop($trail);
        }

        return new self(...$trail);
    }

    public function first(): ?Facet
    {
        return array_first($this->facets);
    }

    public function last(): ?Facet
    {
        return array_last($this->facets);
    }

    public function isEmpty(): bool
    {
        return [] === $this->facets;
    }

    /**
     * @return list<Facet>
     */
    public function toArray(): array
    {
        return $this->facets;
    }

    /**
     * @return \ArrayIterator<int, Facet>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->facets);
    }

    public function count(): int
    {
        return count($this->facets);
    }
}
