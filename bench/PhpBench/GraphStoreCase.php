<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\PhpBench;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bench;
use Dpi\Graph\Source;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\Iterations;
use PhpBench\Attributes\OutputTimeUnit;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use PhpBench\Attributes\Warmup;

/**
 * What every PHPBench benchmark shares: a subject per operation of T, timed on
 * every server store (Stores::provide()).
 *
 * PHPBench runs each iteration in a separate process, and setUp() at the start
 * connects to the store, loads the synthetic graph when the store does not
 * contain that graph yet (untimed), and opens the operations on the graph. Each
 * timed call (rev) takes the next pair, and the warmup call before the timed
 * calls
 * fills whatever cache the store has, so the times are warm calls;
 * `graph:bench` also reports the first, cold one.
 *
 * @template T of Bench\Operations\StoreOperations
 */
#[ParamProviders('provideStores')]
#[BeforeMethods('setUp')]
#[Revs(Bench\Operations\StoreOperations::PAIRS)]
#[Iterations(5)]
#[Warmup(1)]
#[OutputTimeUnit(timeUnit: 'milliseconds', precision: 3)]
abstract class GraphStoreCase
{
    /**
     * @var T
     */
    final protected Bench\Operations\StoreOperations $operations;

    /**
     * @return \Generator<string, array{store: string, nodes: int}>
     */
    final public function provideStores(): \Generator
    {
        yield from Bench\Stores::provide();
    }

    /**
     * @param array{store: string, nodes: int} $params
     */
    final public function setUp(array $params): void
    {
        $graph = new AdapterGraphStore(Bench\Stores::adapter($params['store'], $params['nodes']));
        Bench\Stores::ensureGraph($graph, new Source\Bench\GraphGenerator($params['nodes']), Bench\Operations\StoreOperations::HOPS);
        $this->operations = $this->operations();
        $this->operations->open($graph, $params['nodes']);
    }

    /**
     * The operations the subjects time.
     *
     * @return T
     */
    abstract protected function operations(): Bench\Operations\StoreOperations;
}
