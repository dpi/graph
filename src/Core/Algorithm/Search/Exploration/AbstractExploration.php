<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Exploration;

use Dpi\Graph\Algorithm;

/**
 * Base class for explorations: provides routeData() from the adapter route data
 * reader, which every exploration shares.
 */
abstract class AbstractExploration implements ExplorationInterface
{
    /**
     * @param \Closure(list<string>, list<array{0: string, 1: string}>): Algorithm\Search\Route\RouteData $routeData
     */
    public function __construct(
        private readonly \Closure $routeData,
    ) {
    }

    final public function routeData(array $ids, array $edges): Algorithm\Search\Route\RouteData
    {
        return ($this->routeData)($ids, $edges);
    }
}
