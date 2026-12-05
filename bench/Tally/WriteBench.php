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
    #[ExpectedFor('ladybug', instructions: '1.428M', cycles: '1.904M', memory: '6.086KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '153.8K', cycles: '285.4K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '153.8K', cycles: '285.1K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '154.5K', cycles: '295.8K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:full', instructions: '154.5K', cycles: '295.5K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '154.5K', cycles: '295.6K', memory: '4.883KiB')]
    public function benchUpsertNode(string $store): void
    {
        $this->operations->upsertNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.873M', cycles: '4.704M', memory: '6.406KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '267.5K', cycles: '483.3K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '267.6K', cycles: '482.8K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '267.6K', cycles: '482.7K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:full', instructions: '267.6K', cycles: '482.4K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '267.6K', cycles: '482.5K', memory: '4.445KiB')]
    public function benchConnect(string $store): void
    {
        $this->operations->connect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '2.684M', cycles: '3.376M', memory: '5.023KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '281.7K', cycles: '513.0K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '281.8K', cycles: '512.5K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '281.8K', cycles: '513.1K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:full', instructions: '281.8K', cycles: '513.5K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '281.8K', cycles: '512.9K', memory: '3.352KiB')]
    public function benchDeleteNode(string $store): void
    {
        $this->operations->deleteNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.453M', cycles: '4.165M', memory: '5.758KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '211.4K', cycles: '373.2K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '211.4K', cycles: '373.2K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '211.4K', cycles: '373.2K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:full', instructions: '211.4K', cycles: '373.5K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '211.4K', cycles: '373.0K', memory: '3.875KiB')]
    public function benchDisconnect(string $store): void
    {
        $this->operations->disconnect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '1.026M', cycles: '1.329M', memory: '3.523KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '116.7K', cycles: '211.9K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '116.7K', cycles: '211.6K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '116.7K', cycles: '211.9K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:full', instructions: '116.7K', cycles: '212.3K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '116.7K', cycles: '211.8K', memory: '2.719KiB')]
    public function benchDeletePath(string $store): void
    {
        $this->operations->deletePath();
    }
}
