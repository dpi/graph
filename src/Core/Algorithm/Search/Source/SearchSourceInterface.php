<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Source;

use Dpi\Graph\Algorithm;

/**
 * Reads the graph for the default algorithms (DefaultAlgorithms). An adapter
 * implements explore() by returning a FrontierExploration, RadiusExploration or
 * WholeGraphExploration with adapter-specific read functions.
 */
interface SearchSourceInterface
{
    /**
     * Starts reading the graph around $from (a qualified id, see StorageIds),
     * up to $maxHops hops.
     *
     * @param positive-int $maxHops
     */
    public function explore(string $from, int $maxHops, Algorithm\Search\SearchScope $scope): Algorithm\Search\Exploration\ExplorationInterface;
}
