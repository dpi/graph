<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Profile;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Profile;
use Symfony\Component\Stopwatch\Stopwatch;

/**
 * How long one graph query took.
 *
 * At Profiling::Store, when the store reports figures, the timing also contains
 * what the store spent on the query (GraphStoreInterface::lastLoad()). The
 * figures are the graph load time, how many nodes and edges were read, and the
 * cache.
 */
final readonly class Timing
{
    /**
     * @param string $query
     *   what was asked, such as `reachable(node:12, in)`
     * @param float $ms
     *   milliseconds, by wall clock
     * @param bool $shared
     *   whether the query belongs to another row, and was reused rather than
     *   run again
     * @param Profile\GraphLoad|null $store
     *   the figures the store reports, when asked for and reported
     */
    public function __construct(
        public string $query,
        public float $ms,
        public bool $shared = false,
        public ?Profile\GraphLoad $store = null,
    ) {
    }

    /**
     * Runs $query on $graph, timed unless $profiling is off.
     *
     * @template T
     *
     * @param \Closure(GraphStoreInterface): T $query
     *
     * @return array{0: T, 1: self|null}
     *   the query result, and the query timing (null when not profiling)
     */
    public static function measure(Profiling $profiling, string $label, GraphStoreInterface $graph, \Closure $query): array
    {
        if (Profiling::Off === $profiling) {
            return [$query($graph), null];
        }

        $event = (new Stopwatch(true))->start($label);
        $result = $query($graph);
        $ms = $event->stop()->getDuration();

        return [
            $result,
            new self(
                query: $label,
                ms: $ms,
                shared: false,
                store: Profiling::Store === $profiling ? $graph->lastLoad() : null,
            ),
        ];
    }

    /**
     * Marks the same query as reused by another row.
     */
    #[\NoDiscard]
    public function asShared(): self
    {
        return clone($this, ['shared' => true]);
    }
}
