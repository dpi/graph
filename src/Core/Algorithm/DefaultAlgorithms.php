<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;

/**
 * The default algorithm services.
 *
 * Fewest hops, cheapest paths and reachable search in PHP over the data from a
 * SearchSourceInterface. Neighbours reads edges with the adapter edges()
 * method.
 *
 * Without a search source, AdapterSearchSource reads the whole graph with the
 * public adapter methods on every search.
 */
final readonly class DefaultAlgorithms
{
    private Search\Source\SearchSourceInterface $source;
    private Adapter\Storage\StorageIds $ids;

    public function __construct(
        private Adapter\GraphAdapterInterface $adapter,
        ?Search\Source\SearchSourceInterface $source = null,
        ?Adapter\Storage\StorageIds $ids = null,
    ) {
        $this->source = $source ?? new Search\Source\AdapterSearchSource($adapter);
        $this->ids = $ids ?? new Adapter\Storage\StorageIds($adapter->idProperty());
    }

    public function fewestHops(): FewestHops\BreadthFirstFewestHops
    {
        return new FewestHops\BreadthFirstFewestHops($this->source, $this->ids);
    }

    public function cheapestPaths(): CheapestPaths\UniformCostCheapestPaths
    {
        return new CheapestPaths\UniformCostCheapestPaths($this->source, $this->ids);
    }

    public function reachable(): Reachable\BreadthFirstReachable
    {
        return new Reachable\BreadthFirstReachable($this->source, $this->ids);
    }

    public function neighbours(): Neighbours\EdgeCriteriaNeighbours
    {
        return new Neighbours\EdgeCriteriaNeighbours($this->adapter);
    }

    /**
     * All the default services, keyed by algorithm interface.
     */
    public function all(): Algorithms
    {
        return new Algorithms([
            FewestHops\FewestHops::class => $this->fewestHops(),
            CheapestPaths\CheapestPaths::class => $this->cheapestPaths(),
            Reachable\Reachable::class => $this->reachable(),
            Neighbours\Neighbours::class => $this->neighbours(),
        ]);
    }
}
