<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Tally;

use Dpi\Graph\Bench;
use Tally\Attribute\DataProvider;
use Tally\Attribute\ExpectedFor;
use Tally\Attribute\Warmup;

/**
 * The writes of WriteOperations, counted on the embedded stores.
 *
 * The scratch nodes and paths the deletes take are made before each case, for
 * every case: Tally gives a class one set of hooks. The database copy of each
 * case is thrown away, so nothing is cleaned up.
 *
 * @extends StoreCase<Bench\Operations\WriteOperations>
 */
#[Warmup(1)]
final class WriteBench extends StoreCase
{
    protected function operations(): Bench\Operations\WriteOperations
    {
        return new Bench\Operations\WriteOperations();
    }

    protected function prepare(): void
    {
        $this->operations->createNodes();
        $this->operations->createPaths();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '1.623M', cycles: '2.100M', memory: '6.078KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '139.0K', cycles: '276.6K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '139.0K', cycles: '277.1K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '139.0K', cycles: '277.0K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:full', instructions: '139.0K', cycles: '276.4K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '139.0K', cycles: '277.1K', memory: '4.883KiB')]
    public function benchUpsertNode(string $store): void
    {
        $this->operations->upsertNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.873M', cycles: '4.704M', memory: '6.406KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '255.8K', cycles: '453.4K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '255.8K', cycles: '453.4K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '255.8K', cycles: '453.8K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:full', instructions: '255.8K', cycles: '454.1K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '255.8K', cycles: '454.2K', memory: '4.445KiB')]
    public function benchConnect(string $store): void
    {
        $this->operations->connect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '2.815M', cycles: '3.595M', memory: '5.023KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '255.2K', cycles: '479.8K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '255.2K', cycles: '480.0K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '255.2K', cycles: '480.4K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:full', instructions: '255.2K', cycles: '480.1K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '255.2K', cycles: '480.6K', memory: '3.352KiB')]
    public function benchDeleteNode(string $store): void
    {
        $this->operations->deleteNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.296M', cycles: '4.049M', memory: '5.758KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '205.2K', cycles: '358.9K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '205.2K', cycles: '359.3K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '205.2K', cycles: '359.2K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:full', instructions: '205.2K', cycles: '359.2K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '205.2K', cycles: '359.2K', memory: '3.875KiB')]
    public function benchDisconnect(string $store): void
    {
        $this->operations->disconnect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '928.6K', cycles: '1.236M', memory: '3.523KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '105.6K', cycles: '198.2K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '105.6K', cycles: '198.6K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '105.6K', cycles: '198.6K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:full', instructions: '105.6K', cycles: '198.2K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '105.6K', cycles: '198.6K', memory: '2.719KiB')]
    public function benchDeletePath(string $store): void
    {
        $this->operations->deletePath();
    }
}
