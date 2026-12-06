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
    #[ExpectedFor('ladybug', instructions: '4.966M', cycles: '7.447M', memory: '6.164KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '5.346M', cycles: '6.408M', memory: '820.3KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '474.6K', cycles: '715.4K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '655.7K', cycles: '960.7K', memory: '12.27KiB')]
    #[ExpectedFor('sqlite:full', instructions: '40.06M', cycles: '45.75M', memory: '620.1KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '4.780M', cycles: '5.433M', memory: '176.6KiB')]
    public function benchFewestHops(string $store): void
    {
        $this->operations->fewestHops();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '24.69M', cycles: '29.79M', memory: '233.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '4.962M', cycles: '6.384M', memory: '805.9KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '486.1K', cycles: '727.0K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '896.8K', cycles: '1.293M', memory: '12.84KiB')]
    #[ExpectedFor('sqlite:full', instructions: '94.97M', cycles: '115.3M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '9.308M', cycles: '10.88M', memory: '219.4KiB')]
    public function benchFewestHopsFiltered(string $store): void
    {
        $this->operations->fewestHopsFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '142.8M', cycles: '160.5M', memory: '1.483MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '35.75M', cycles: '40.20M', memory: '1.808MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '28.71M', cycles: '31.71M', memory: '964.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '78.73M', cycles: '92.24M', memory: '1.216MiB')]
    #[ExpectedFor('sqlite:full', instructions: '107.7M', cycles: '125.4M', memory: '1.398MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '79.15M', cycles: '86.63M', memory: '1.162MiB')]
    public function benchCheapest(string $store): void
    {
        $this->operations->cheapest();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '144.6M', cycles: '162.3M', memory: '1.518MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '37.92M', cycles: '42.39M', memory: '1.964MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '29.11M', cycles: '32.04M', memory: '964.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '80.54M', cycles: '94.14M', memory: '1.251MiB')]
    #[ExpectedFor('sqlite:full', instructions: '111.7M', cycles: '130.1M', memory: '1.464MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '80.97M', cycles: '89.17M', memory: '1.198MiB')]
    public function benchCheapestCapped(string $store): void
    {
        $this->operations->cheapestCapped();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '173.4M', cycles: '195.2M', memory: '1.962MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '58.18M', cycles: '65.26M', memory: '2.305MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '51.78M', cycles: '57.75M', memory: '1.446MiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '117.3M', cycles: '135.6M', memory: '1.706MiB')]
    #[ExpectedFor('sqlite:full', instructions: '149.8M', cycles: '178.7M', memory: '1.898MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '112.2M', cycles: '125.0M', memory: '1.665MiB')]
    public function benchCheapestFiltered(string $store): void
    {
        $this->operations->cheapestFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '11.83M', cycles: '15.85M', memory: '177.3KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '8.844M', cycles: '10.52M', memory: '893.5KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.968M', cycles: '4.711M', memory: '167.1KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '5.845M', cycles: '7.061M', memory: '186.7KiB')]
    #[ExpectedFor('sqlite:full', instructions: '43.55M', cycles: '49.77M', memory: '620.0KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.587M', cycles: '6.582M', memory: '182.6KiB')]
    public function benchReachable(string $store): void
    {
        $this->operations->reachable();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '15.37M', cycles: '19.15M', memory: '188.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '7.762M', cycles: '9.658M', memory: '870.6KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.281M', cycles: '3.962M', memory: '150.5KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '7.887M', cycles: '9.723M', memory: '170.0KiB')]
    #[ExpectedFor('sqlite:full', instructions: '97.77M', cycles: '118.8M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '6.529M', cycles: '7.808M', memory: '165.9KiB')]
    public function benchReachableFiltered(string $store): void
    {
        $this->operations->reachableFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '5.153M', cycles: '6.412M', memory: '12.48KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '545.8K', cycles: '737.2K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '545.7K', cycles: '739.3K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '545.8K', cycles: '738.7K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:full', instructions: '545.8K', cycles: '739.4K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '545.8K', cycles: '739.4K', memory: '12.13KiB')]
    public function benchLoadPath(string $store): void
    {
        $this->operations->loadPath();
    }
}
