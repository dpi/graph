<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Tally;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bench;
use Dpi\Graph\Source;
use Tally\Attribute\Before;
use Tally\ScratchDirectory;

/**
 * What the Tally benchmarks share: a benchmark per operation of T, counted on
 * each embedded store (stores()).
 *
 * Tally counts instructions, cycles and memory in the PHP process, under
 * Valgrind, so Tally counts what the embedded stores do, all of which happens
 * in that process; the work of a server would be missed, so PHPBench times the
 * servers. Each case runs on a separate copy of the store database (Template),
 * in the case scratch directory, with a graph of NODES nodes.
 * A warmup call before the counted one (#[Warmup(1)] on each class) fills
 * whatever cache the store has, as the PHPBench warmup does.
 *
 * @template T of Bench\Operations\StoreOperations
 */
abstract class StoreCase
{
    /**
     * Nodes in the graph, fixed, since the expected numbers are for one size.
     *
     * Smaller than the BENCH_NODES default of PHPBench: the counts are the same
     * every run at any size, and the simulation of Tally runs about 50 times
     * slower than PHP, so a smaller graph keeps the suite quick. 1000 is the
     * fewest nodes StoreOperations::ids() needs.
     */
    private const NODES = 1000;

    /**
     * @var T
     */
    final protected Bench\Operations\StoreOperations $operations;

    final public function __construct(
        private readonly ScratchDirectory $scratch,
    ) {
    }

    /**
     * One data set per embedded store, named and given the store as in Stores.
     *
     * @return \Generator<string, array{string}>
     */
    final public static function stores(): \Generator
    {
        foreach (Bench\Stores::EMBEDDED as $store) {
            yield $store => [$store];
        }
    }

    #[Before]
    final public function open(string $store): void
    {
        $generator = new Source\Bench\GraphGenerator(self::NODES);
        $graph = new AdapterGraphStore(Bench\Stores::adapter($store, self::NODES, Template::copy($store, $generator, $this->scratch->path())));
        $this->operations = $this->operations();
        $this->operations->open($graph, self::NODES);
        $this->prepare();
    }

    /**
     * The operations the benchmarks count.
     *
     * @return T
     */
    abstract protected function operations(): Bench\Operations\StoreOperations;

    /**
     * Whatever else a case needs before the case calls, once the store is open;
     * not counted.
     */
    protected function prepare(): void
    {
    }
}
