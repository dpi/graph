<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Operations;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

final class WriteOperations extends StoreOperations
{
    /**
     * One per call: a warmup call and PAIRS more.
     */
    private const SCRATCH = self::PAIRS + 1;

    /**
     * @var list<array{0: Id\NodeId, 1: Id\NodeId}>
     */
    private array $nodes = [];

    /**
     * @var list<Id\PathId>
     *   scratch saved paths not yet used
     */
    private array $paths = [];

    /**
     * @var list<string>
     *   every scratch node and path created, for cleanUp()
     */
    private array $created = [];

    /**
     * Writes so far: the value of each write, different every call but the same
     * every run, so Tally counts the same.
     */
    private int $writes = 0;

    public function upsertNode(): void
    {
        $a = $this->pair()->from;
        $this->graph->upsertNode($a, Props\NodeProps::of(['visits' => ++$this->writes]));
    }

    public function connect(): void
    {
        $pair = $this->pair();
        $this->graph->connect($pair->from, $pair->to, Props\EdgeProps::of(['minutes' => ++$this->writes]));
    }

    public function deleteNode(): void
    {
        $this->graph->deleteNode($this->take($this->nodes)[1]);
    }

    public function disconnect(): void
    {
        [$from, $to] = $this->take($this->nodes);
        $this->graph->disconnect($from, $to);
    }

    public function deletePath(): void
    {
        $this->graph->deletePath($this->take($this->paths));
    }

    public function createNodes(): void
    {
        for ($i = 0; $i < self::SCRATCH; $i++) {
            $a = $this->pair()->from;
            $id = Id\NodeId::of('bench-scratch-' . $i);
            $this->graph->upsertNode($id, Props\NodeProps::of(['scratch' => true]));
            $this->graph->connect($a, $id, Props\EdgeProps::of(['minutes' => 1]));
            $this->nodes[] = [$a, $id];
            $this->created[] = $id->value;
        }
    }

    public function createPaths(): void
    {
        for ($i = 0; $i < self::SCRATCH; $i++) {
            $id = Id\PathId::of('bench-scratch-' . $i);
            $pair = $this->pair();
            $this->graph->savePath($id, [$pair->from, $pair->to], Props\Props::of(['name' => 'scratch']));
            $this->paths[] = $id;
            $this->created[] = $id->value;
        }
    }

    public function cleanUp(): void
    {
        foreach ($this->created as $id) {
            $this->graph->deletePath(Id\PathId::of($id));
            $this->graph->deleteNode(Id\NodeId::of($id));
        }
    }

    /**
     * The next scratch entry: [source, scratch node] for a node, a path id for
     * a path.
     *
     * @template T
     *
     * @param list<T> $from
     *
     * @return T
     */
    private function take(array &$from): mixed
    {
        return array_shift($from) ?? throw new \LogicException(sprintf('Out of scratch entries: more than %d calls', self::SCRATCH));
    }
}
