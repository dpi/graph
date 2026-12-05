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
    #[ExpectedFor('ladybug', instructions: '4.947M', cycles: '7.431M', memory: '6.164KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '5.347M', cycles: '6.544M', memory: '820.3KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '474.5K', cycles: '714.0K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '668.9K', cycles: '997.9K', memory: '12.27KiB')]
    #[ExpectedFor('sqlite:full', instructions: '40.06M', cycles: '45.85M', memory: '620.1KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '4.859M', cycles: '5.518M', memory: '176.6KiB')]
    public function benchFewestHops(string $store): void
    {
        $this->operations->fewestHops();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '24.69M', cycles: '29.95M', memory: '233.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '4.961M', cycles: '6.356M', memory: '805.9KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '486.1K', cycles: '727.2K', memory: '8.195KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '912.1K', cycles: '1.326M', memory: '12.84KiB')]
    #[ExpectedFor('sqlite:full', instructions: '94.97M', cycles: '116.5M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '9.388M', cycles: '11.01M', memory: '219.4KiB')]
    public function benchFewestHopsFiltered(string $store): void
    {
        $this->operations->fewestHopsFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '142.3M', cycles: '159.1M', memory: '1.491MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '35.75M', cycles: '40.26M', memory: '1.808MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '28.79M', cycles: '32.60M', memory: '972.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '79.41M', cycles: '94.54M', memory: '1.224MiB')]
    #[ExpectedFor('sqlite:full', instructions: '107.7M', cycles: '124.9M', memory: '1.398MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '79.65M', cycles: '88.06M', memory: '1.170MiB')]
    public function benchCheapest(string $store): void
    {
        $this->operations->cheapest();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '144.1M', cycles: '161.6M', memory: '1.526MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '37.93M', cycles: '42.43M', memory: '1.964MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '29.18M', cycles: '33.05M', memory: '972.8KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '81.23M', cycles: '96.35M', memory: '1.259MiB')]
    #[ExpectedFor('sqlite:full', instructions: '111.7M', cycles: '129.7M', memory: '1.464MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '81.46M', cycles: '89.84M', memory: '1.205MiB')]
    public function benchCheapestCapped(string $store): void
    {
        $this->operations->cheapestCapped();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '172.9M', cycles: '194.6M', memory: '1.970MiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '58.18M', cycles: '65.29M', memory: '2.305MiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '51.82M', cycles: '57.88M', memory: '1.453MiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '118.2M', cycles: '137.3M', memory: '1.714MiB')]
    #[ExpectedFor('sqlite:full', instructions: '149.8M', cycles: '177.8M', memory: '1.898MiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '112.7M', cycles: '125.8M', memory: '1.673MiB')]
    public function benchCheapestFiltered(string $store): void
    {
        $this->operations->cheapestFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '11.83M', cycles: '16.30M', memory: '177.3KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '8.845M', cycles: '10.68M', memory: '893.5KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.994M', cycles: '4.888M', memory: '167.1KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '5.904M', cycles: '7.146M', memory: '186.7KiB')]
    #[ExpectedFor('sqlite:full', instructions: '43.55M', cycles: '50.23M', memory: '620.0KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.659M', cycles: '6.637M', memory: '182.6KiB')]
    public function benchReachable(string $store): void
    {
        $this->operations->reachable();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '15.36M', cycles: '19.12M', memory: '188.9KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '7.762M', cycles: '9.647M', memory: '870.6KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '3.308M', cycles: '4.116M', memory: '150.5KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '7.986M', cycles: '9.812M', memory: '170.0KiB')]
    #[ExpectedFor('sqlite:full', instructions: '97.77M', cycles: '120.1M', memory: '973.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '6.590M', cycles: '7.923M', memory: '165.9KiB')]
    public function benchReachableFiltered(string $store): void
    {
        $this->operations->reachableFiltered();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '5.153M', cycles: '6.412M', memory: '12.48KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '548.5K', cycles: '744.5K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '548.4K', cycles: '743.7K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '548.5K', cycles: '742.0K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:full', instructions: '548.5K', cycles: '741.9K', memory: '12.13KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '548.5K', cycles: '742.7K', memory: '12.13KiB')]
    public function benchLoadPath(string $store): void
    {
        $this->operations->loadPath();
    }
}
