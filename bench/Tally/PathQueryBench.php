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
 * The path queries of PathQueryOperations, counted on the embedded stores.
 *
 * @extends StoreCase<Bench\Operations\PathQueryOperations>
 */
#[Warmup(1)]
final class PathQueryBench extends StoreCase
{
    protected function operations(): Bench\Operations\PathQueryOperations
    {
        return new Bench\Operations\PathQueryOperations();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '4.764M', cycles: '7.412M', memory: '6.164KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '5.053M', cycles: '6.079M', memory: '820.3KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '452.3K', cycles: '687.7K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '613.8K', cycles: '909.9K', memory: '12.27KiB')]
    #[ExpectedFor('sqlite:full', instructions: '35.51M', cycles: '40.69M', memory: '620.1KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '4.382M', cycles: '5.036M', memory: '176.6KiB')]
    public function benchFewestHops(string $store): void
    {
        $this->operations->fewestHops();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '22.62M', cycles: '27.47M', memory: '233.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '4.692M', cycles: '6.099M', memory: '805.9KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '465.8K', cycles: '702.4K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '848.2K', cycles: '1.237M', memory: '12.84KiB')]
    #[ExpectedFor('sqlite:full', instructions: '86.08M', cycles: '104.6M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '8.533M', cycles: '9.899M', memory: '219.4KiB')]
    public function benchFewestHopsFiltered(string $store): void
    {
        $this->operations->fewestHopsFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '130.2M', cycles: '145.4M', memory: '1.483MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '33.30M', cycles: '37.10M', memory: '1.808MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '26.54M', cycles: '28.78M', memory: '964.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '71.75M', cycles: '83.77M', memory: '1.216MiB')]
    #[ExpectedFor('sqlite:full', instructions: '98.42M', cycles: '111.1M', memory: '1.398MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '73.52M', cycles: '80.08M', memory: '1.162MiB')]
    public function benchCheapest(string $store): void
    {
        $this->operations->cheapest();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '131.8M', cycles: '147.4M', memory: '1.518MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '35.35M', cycles: '39.22M', memory: '1.964MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '26.86M', cycles: '29.01M', memory: '964.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '73.34M', cycles: '85.47M', memory: '1.251MiB')]
    #[ExpectedFor('sqlite:full', instructions: '102.0M', cycles: '114.9M', memory: '1.464MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '75.05M', cycles: '82.30M', memory: '1.198MiB')]
    public function benchCheapestCapped(string $store): void
    {
        $this->operations->cheapestCapped();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '158.2M', cycles: '176.9M', memory: '1.962MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '53.97M', cycles: '60.06M', memory: '2.305MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '47.83M', cycles: '52.69M', memory: '1.446MiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '107.1M', cycles: '123.4M', memory: '1.706MiB')]
    #[ExpectedFor('sqlite:full', instructions: '136.7M', cycles: '160.4M', memory: '1.898MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '103.6M', cycles: '114.2M', memory: '1.665MiB')]
    public function benchCheapestFiltered(string $store): void
    {
        $this->operations->cheapestFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '10.93M', cycles: '14.92M', memory: '177.3KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '8.229M', cycles: '10.05M', memory: '893.5KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.624M', cycles: '4.361M', memory: '167.1KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '5.331M', cycles: '6.480M', memory: '186.7KiB')]
    #[ExpectedFor('sqlite:full', instructions: '38.67M', cycles: '44.12M', memory: '620.0KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.121M', cycles: '6.085M', memory: '182.6KiB')]
    public function benchReachable(string $store): void
    {
        $this->operations->reachable();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '14.21M', cycles: '17.93M', memory: '188.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '7.237M', cycles: '9.130M', memory: '870.6KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.004M', cycles: '3.671M', memory: '150.5KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '7.242M', cycles: '9.023M', memory: '170.0KiB')]
    #[ExpectedFor('sqlite:full', instructions: '88.63M', cycles: '107.8M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.994M', cycles: '7.160M', memory: '165.9KiB')]
    public function benchReachableFiltered(string $store): void
    {
        $this->operations->reachableFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '5.153M', cycles: '6.412M', memory: '12.48KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '501.5K', cycles: '691.5K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '501.4K', cycles: '692.1K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '501.6K', cycles: '691.4K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:full', instructions: '501.4K', cycles: '689.9K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '501.6K', cycles: '690.3K', memory: '12.13KiB')]
    public function benchLoadPath(string $store): void
    {
        $this->operations->loadPath();
    }
}
