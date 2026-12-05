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
 * The reads with criteria of CriteriaOperations, counted on the embedded
 * stores.
 *
 * @extends StoreCase<Bench\Operations\CriteriaOperations>
 */
#[Warmup(1)]
final class CriteriaBench extends StoreCase
{
    protected function operations(): Bench\Operations\CriteriaOperations
    {
        return new Bench\Operations\CriteriaOperations();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '20.43M', cycles: '30.07M', memory: '11.48KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '15.49M', cycles: '21.55M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '15.49M', cycles: '21.21M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '15.49M', cycles: '21.54M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:full', instructions: '15.49M', cycles: '21.65M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '15.49M', cycles: '21.61M', memory: '10.48KiB')]
    public function benchNodesVerbatim(string $store): int
    {
        return $this->operations->nodesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '20.73M', cycles: '30.26M', memory: '11.55KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '15.79M', cycles: '21.76M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '15.79M', cycles: '22.37M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '15.79M', cycles: '21.70M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:full', instructions: '15.79M', cycles: '21.61M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '15.79M', cycles: '21.65M', memory: '10.55KiB')]
    public function benchNodesText(string $store): int
    {
        return $this->operations->nodesText();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '92.74M', cycles: '132.9M', memory: '11.02KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '78.19M', cycles: '109.2M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '78.19M', cycles: '109.0M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '78.18M', cycles: '109.0M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:full', instructions: '78.18M', cycles: '109.3M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '78.18M', cycles: '109.4M', memory: '10.18KiB')]
    public function benchEdgesVerbatim(string $store): int
    {
        return $this->operations->edgesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '86.32M', cycles: '124.0M', memory: '11.33KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '71.70M', cycles: '99.84M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '71.70M', cycles: '100.3M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '71.70M', cycles: '99.47M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:full', instructions: '71.70M', cycles: '99.56M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '71.70M', cycles: '99.55M', memory: '10.48KiB')]
    public function benchEdgesNarrow(string $store): int
    {
        return $this->operations->edgesNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '2.838M', cycles: '3.993M', memory: '24.90KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '2.515M', cycles: '3.565M', memory: '30.62KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '2.515M', cycles: '3.567M', memory: '30.62KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '2.515M', cycles: '3.565M', memory: '30.62KiB')]
    #[ExpectedFor('sqlite:full', instructions: '2.515M', cycles: '3.564M', memory: '30.62KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '2.515M', cycles: '3.568M', memory: '30.62KiB')]
    public function benchNodesByIds(string $store): int
    {
        return $this->operations->nodesByIds();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '13.60M', cycles: '18.69M', memory: '287.0KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '11.73M', cycles: '16.36M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '11.72M', cycles: '16.40M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '11.73M', cycles: '16.41M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:full', instructions: '11.72M', cycles: '16.40M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '11.73M', cycles: '16.41M', memory: '292.3KiB')]
    public function benchEdgesOfMany(string $store): int
    {
        return $this->operations->edgesOfMany();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '8.158M', cycles: '11.22M', memory: '29.20KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '6.292M', cycles: '8.989M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '6.290M', cycles: '8.928M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '6.292M', cycles: '8.964M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:full', instructions: '6.292M', cycles: '8.962M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '6.292M', cycles: '8.962M', memory: '34.93KiB')]
    public function benchEdgesFromNarrow(string $store): int
    {
        return $this->operations->edgesFromNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '1.441M', cycles: '1.676M', memory: '7.523KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '484.2K', cycles: '530.5K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '484.2K', cycles: '530.6K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '484.2K', cycles: '530.8K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:full', instructions: '484.2K', cycles: '531.2K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '484.2K', cycles: '530.8K', memory: '3.555KiB')]
    public function benchNodesPage(string $store): int
    {
        return $this->operations->nodesPage();
    }
}
