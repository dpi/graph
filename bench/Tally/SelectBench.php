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
    #[ExpectedFor('ladybug', instructions: '33.48M', cycles: '53.61M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '28.13M', cycles: '44.77M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '28.14M', cycles: '44.56M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '28.13M', cycles: '45.02M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '28.13M', cycles: '44.87M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '28.13M', cycles: '44.99M', memory: '5.563KiB')]
    public function benchNodes(string $store): int
    {
        return $this->operations->nodes();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '197.5M', cycles: '287.7M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '182.9M', cycles: '267.4M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '182.9M', cycles: '267.5M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '182.8M', cycles: '267.2M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '182.8M', cycles: '267.3M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '182.8M', cycles: '267.1M', memory: '6.922KiB')]
    public function benchEdges(string $store): int
    {
        return $this->operations->edges();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '34.12M', cycles: '54.94M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '28.77M', cycles: '45.79M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '28.79M', cycles: '45.64M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '28.77M', cycles: '45.82M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '28.77M', cycles: '45.82M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '28.77M', cycles: '45.73M', memory: '5.563KiB')]
    public function benchScanNodesVerbatim(string $store): int
    {
        return $this->operations->scanNodesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '35.02M', cycles: '56.07M', memory: '9.094KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '29.66M', cycles: '46.79M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '29.67M', cycles: '46.76M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '29.67M', cycles: '46.93M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:full', instructions: '29.67M', cycles: '47.08M', memory: '5.563KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '29.66M', cycles: '46.82M', memory: '5.563KiB')]
    public function benchScanNodesText(string $store): int
    {
        return $this->operations->scanNodesText();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '202.1M', cycles: '295.9M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '187.5M', cycles: '275.0M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '187.6M', cycles: '275.2M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '187.5M', cycles: '274.3M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '187.5M', cycles: '274.2M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '187.5M', cycles: '274.2M', memory: '6.922KiB')]
    public function benchScanEdgesVerbatim(string $store): int
    {
        return $this->operations->scanEdgesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '202.6M', cycles: '296.3M', memory: '10.27KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '188.0M', cycles: '275.6M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '188.0M', cycles: '275.5M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '188.0M', cycles: '274.9M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:full', instructions: '188.0M', cycles: '274.9M', memory: '6.922KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '188.0M', cycles: '274.9M', memory: '6.922KiB')]
    public function benchScanEdgesNarrow(string $store): int
    {
        return $this->operations->scanEdgesNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '21.58M', cycles: '28.02M', memory: '14.63KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '4.628M', cycles: '7.499M', memory: '14.08KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '4.626M', cycles: '7.473M', memory: '14.08KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '4.637M', cycles: '7.517M', memory: '14.08KiB')]
    #[ExpectedFor('sqlite:full', instructions: '4.637M', cycles: '7.518M', memory: '14.08KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '4.637M', cycles: '7.517M', memory: '14.08KiB')]
    public function benchLoadNodesOneByOne(string $store): int
    {
        return $this->operations->loadNodesOneByOne();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '89.91M', cycles: '111.2M', memory: '27.02KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '18.10M', cycles: '26.45M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '18.11M', cycles: '26.45M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '18.09M', cycles: '26.40M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:full', instructions: '18.09M', cycles: '26.40M', memory: '27.09KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '18.10M', cycles: '26.40M', memory: '27.09KiB')]
    public function benchEdgesOfOneByOne(string $store): int
    {
        return $this->operations->edgesOfOneByOne();
    }
}
