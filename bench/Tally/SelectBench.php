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
 * The reads without criteria of SelectOperations, the baseline of
 * CriteriaBench, counted on the embedded stores.
 *
 * @extends StoreCase<Bench\Operations\SelectOperations>
 */
#[Warmup(1)]
final class SelectBench extends StoreCase
{
    protected function operations(): Bench\Operations\SelectOperations
    {
        return new Bench\Operations\SelectOperations();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '36.61M', cycles: '57.59M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '30.74M', cycles: '48.02M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '30.74M', cycles: '47.84M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '30.74M', cycles: '48.32M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '30.74M', cycles: '48.23M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '30.74M', cycles: '48.35M', memory: '5.563KiB')]
    public function benchNodes(string $store): int
    {
        return $this->operations->nodes();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '214.7M', cycles: '306.1M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '198.4M', cycles: '285.8M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '198.5M', cycles: '286.4M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '198.5M', cycles: '285.7M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '198.5M', cycles: '285.8M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '198.5M', cycles: '285.8M', memory: '6.922KiB')]
    public function benchEdges(string $store): int
    {
        return $this->operations->edges();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '37.32M', cycles: '58.83M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '31.46M', cycles: '49.45M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '31.47M', cycles: '49.18M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '31.46M', cycles: '49.39M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '31.46M', cycles: '49.39M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '31.46M', cycles: '49.44M', memory: '5.563KiB')]
    public function benchScanNodesVerbatim(string $store): int
    {
        return $this->operations->scanNodesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '38.37M', cycles: '60.15M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '32.49M', cycles: '50.79M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '32.50M', cycles: '50.61M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '32.49M', cycles: '50.68M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '32.49M', cycles: '50.72M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '32.49M', cycles: '50.76M', memory: '5.563KiB')]
    public function benchScanNodesText(string $store): int
    {
        return $this->operations->scanNodesText();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '219.7M', cycles: '313.8M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '203.5M', cycles: '293.6M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '203.6M', cycles: '293.4M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '203.6M', cycles: '293.7M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '203.6M', cycles: '293.7M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '203.6M', cycles: '293.8M', memory: '6.922KiB')]
    public function benchScanEdgesVerbatim(string $store): int
    {
        return $this->operations->scanEdgesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '220.3M', cycles: '315.1M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '204.1M', cycles: '294.7M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '204.2M', cycles: '294.5M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '204.2M', cycles: '294.6M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '204.2M', cycles: '294.8M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '204.2M', cycles: '294.7M', memory: '6.922KiB')]
    public function benchScanEdgesNarrow(string $store): int
    {
        return $this->operations->scanEdgesNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '24.52M', cycles: '30.83M', memory: '14.83KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '5.107M', cycles: '8.052M', memory: '14.28KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '5.107M', cycles: '8.060M', memory: '14.28KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '5.099M', cycles: '8.045M', memory: '14.28KiB')]
    #[ExpectedFor('sqlite:full', instructions: '5.099M', cycles: '8.045M', memory: '14.28KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.099M', cycles: '8.043M', memory: '14.28KiB')]
    public function benchLoadNodesOneByOne(string $store): int
    {
        return $this->operations->loadNodesOneByOne();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '95.27M', cycles: '121.3M', memory: '26.95KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '19.74M', cycles: '28.23M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '19.73M', cycles: '28.20M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '19.73M', cycles: '28.19M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:full', instructions: '19.73M', cycles: '28.20M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '19.73M', cycles: '28.20M', memory: '27.09KiB')]
    public function benchEdgesOfOneByOne(string $store): int
    {
        return $this->operations->edgesOfOneByOne();
    }
}
