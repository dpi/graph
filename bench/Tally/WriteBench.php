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
    #[ExpectedFor('ladybug', instructions: '1.435M', cycles: '1.903M', memory: '6.078KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '153.5K', cycles: '291.8K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '153.5K', cycles: '292.2K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '153.5K', cycles: '292.5K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:full', instructions: '153.5K', cycles: '292.6K', memory: '4.883KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '153.5K', cycles: '292.6K', memory: '4.883KiB')]
    public function benchUpsertNode(string $store): void
    {
        $this->operations->upsertNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.873M', cycles: '4.704M', memory: '6.406KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '266.1K', cycles: '465.1K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '266.1K', cycles: '465.1K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '266.1K', cycles: '465.9K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:full', instructions: '266.1K', cycles: '465.6K', memory: '4.445KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '266.1K', cycles: '465.8K', memory: '4.445KiB')]
    public function benchConnect(string $store): void
    {
        $this->operations->connect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '2.677M', cycles: '3.408M', memory: '5.023KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '280.4K', cycles: '507.4K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '280.5K', cycles: '507.8K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '280.5K', cycles: '508.2K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:full', instructions: '280.5K', cycles: '508.4K', memory: '3.352KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '280.5K', cycles: '508.2K', memory: '3.352KiB')]
    public function benchDeleteNode(string $store): void
    {
        $this->operations->deleteNode();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '3.461M', cycles: '4.181M', memory: '5.758KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '210.4K', cycles: '367.1K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '210.4K', cycles: '367.4K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '210.4K', cycles: '367.6K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:full', instructions: '210.4K', cycles: '367.3K', memory: '3.875KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '210.4K', cycles: '367.7K', memory: '3.875KiB')]
    public function benchDisconnect(string $store): void
    {
        $this->operations->disconnect();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '1.028M', cycles: '1.333M', memory: '3.523KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '116.9K', cycles: '212.0K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '116.9K', cycles: '211.5K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '116.9K', cycles: '211.4K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:full', instructions: '116.9K', cycles: '211.3K', memory: '2.719KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '116.9K', cycles: '211.7K', memory: '2.719KiB')]
    public function benchDeletePath(string $store): void
    {
        $this->operations->deletePath();
    }
}
