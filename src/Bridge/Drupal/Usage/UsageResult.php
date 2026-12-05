<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Usage;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * What one search of UsageResolver found, and what the search cost.
 *
 * When the resolver profiles, the cost is the search itself, then the lookups
 * of the references of each Usage (Usage::$timings).
 *
 * @implements \IteratorAggregate<int, Usage>
 */
final readonly class UsageResult implements \IteratorAggregate, \Countable
{
    /**
     * @param list<Usage> $usages
     * @param Bridge\Profile\Timing|null $search
     *   the timing of the reachable() search that found the usages, or null
     *   when not profiling
     * @param string|null $connection
     *   the name of the connection searched, when the store knows the name
     */
    public function __construct(
        public array $usages,
        public ?Bridge\Profile\Timing $search = null,
        public ?string $connection = null,
    ) {
    }

    /**
     * @return \ArrayIterator<int, Usage>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->usages);
    }

    public function count(): int
    {
        return count($this->usages);
    }

    /**
     * Gets the total milliseconds: the search and every lookup that ran, with
     * shared lookups counted once.
     *
     * Null when not profiling.
     */
    public function totalMs(): ?float
    {
        if (null === $this->search) {
            return null;
        }
        $ms = $this->search->ms;
        foreach ($this->usages as $usage) {
            foreach ($usage->timings as $timing) {
                $ms += $timing->shared ? 0.0 : $timing->ms;
            }
        }

        return $ms;
    }
}
