<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\PhpBench;

use Dpi\Graph\Bench;
use PhpBench\Attributes\AfterMethods;
use PhpBench\Attributes\BeforeMethods;

/**
 * The writes of WriteOperations, timed.
 *
 * Before each delete, a before method makes the scratch nodes or paths to
 * delete (untimed), and tearDown() removes what is left.
 *
 * @extends GraphStoreCase<Bench\Operations\WriteOperations>
 */
#[AfterMethods('tearDown')]
final class WriteBench extends GraphStoreCase
{
    protected function operations(): Bench\Operations\WriteOperations
    {
        return new Bench\Operations\WriteOperations();
    }

    public function createNodes(): void
    {
        $this->operations->createNodes();
    }

    public function createPaths(): void
    {
        $this->operations->createPaths();
    }

    public function tearDown(): void
    {
        $this->operations->cleanUp();
    }

    public function benchUpsertNode(): void
    {
        $this->operations->upsertNode();
    }

    public function benchConnect(): void
    {
        $this->operations->connect();
    }

    #[BeforeMethods(['setUp', 'createNodes'])]
    public function benchDeleteNode(): void
    {
        $this->operations->deleteNode();
    }

    #[BeforeMethods(['setUp', 'createNodes'])]
    public function benchDisconnect(): void
    {
        $this->operations->disconnect();
    }

    #[BeforeMethods(['setUp', 'createPaths'])]
    public function benchDeletePath(): void
    {
        $this->operations->deletePath();
    }
}
