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
    #[ExpectedFor('ladybug', instructions: '18.50M', cycles: '28.06M', memory: '11.48KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '13.96M', cycles: '19.45M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '13.96M', cycles: '19.33M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '13.95M', cycles: '19.54M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:full', instructions: '13.95M', cycles: '19.47M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '13.95M', cycles: '19.57M', memory: '10.48KiB')]
    public function benchNodesVerbatim(string $store): int
    {
        return $this->operations->nodesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '18.77M', cycles: '28.09M', memory: '11.55KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '14.23M', cycles: '19.44M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '14.22M', cycles: '19.50M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '14.23M', cycles: '19.59M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:full', instructions: '14.24M', cycles: '19.72M', memory: '10.55KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '14.23M', cycles: '19.66M', memory: '10.55KiB')]
    public function benchNodesText(string $store): int
    {
        return $this->operations->nodesText();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '84.42M', cycles: '123.6M', memory: '11.02KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '70.94M', cycles: '100.8M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '70.94M', cycles: '100.9M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '70.97M', cycles: '100.1M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:full', instructions: '70.97M', cycles: '100.1M', memory: '10.18KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '70.97M', cycles: '99.90M', memory: '10.18KiB')]
    public function benchEdgesVerbatim(string $store): int
    {
        return $this->operations->edgesVerbatim();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '78.52M', cycles: '116.8M', memory: '11.33KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '65.00M', cycles: '92.76M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '64.97M', cycles: '92.08M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '65.03M', cycles: '92.01M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:full', instructions: '65.03M', cycles: '91.84M', memory: '10.48KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '65.03M', cycles: '92.00M', memory: '10.48KiB')]
    public function benchEdgesNarrow(string $store): int
    {
        return $this->operations->edgesNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '2.838M', cycles: '3.993M', memory: '24.90KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '2.280M', cycles: '3.295M', memory: '30.41KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '2.281M', cycles: '3.266M', memory: '30.41KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '2.280M', cycles: '3.284M', memory: '30.41KiB')]
    #[ExpectedFor('sqlite:full', instructions: '2.280M', cycles: '3.284M', memory: '30.41KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '2.280M', cycles: '3.286M', memory: '30.41KiB')]
    public function benchNodesByIds(string $store): int
    {
        return $this->operations->nodesByIds();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '12.91M', cycles: '17.93M', memory: '287.0KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '10.74M', cycles: '15.34M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '10.74M', cycles: '15.35M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '10.74M', cycles: '15.35M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:full', instructions: '10.74M', cycles: '15.35M', memory: '292.3KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '10.74M', cycles: '15.36M', memory: '292.3KiB')]
    public function benchEdgesOfMany(string $store): int
    {
        return $this->operations->edgesOfMany();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '7.883M', cycles: '10.89M', memory: '29.20KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '5.739M', cycles: '8.340M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '5.740M', cycles: '8.296M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '5.738M', cycles: '8.311M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:full', instructions: '5.741M', cycles: '8.323M', memory: '34.93KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '5.738M', cycles: '8.325M', memory: '34.93KiB')]
    public function benchEdgesFromNarrow(string $store): int
    {
        return $this->operations->edgesFromNarrow();
    }

    #[DataProvider('stores')]
    #[ExpectedFor('ladybug', instructions: '1.275M', cycles: '1.511M', memory: '7.523KiB')]
    #[ExpectedFor('sqlite:cached-apcu', instructions: '424.1K', cycles: '469.4K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:cached-array', instructions: '424.3K', cycles: '469.9K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:frontier', instructions: '424.3K', cycles: '469.8K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:full', instructions: '424.3K', cycles: '469.4K', memory: '3.555KiB')]
    #[ExpectedFor('sqlite:recursive', instructions: '424.3K', cycles: '469.7K', memory: '3.555KiB')]
    public function benchNodesPage(string $store): int
    {
        return $this->operations->nodesPage();
    }
}
