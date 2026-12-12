<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

/**
 * The maximum cost of a path: the sum of the edge property $prop along the path
 * is at most $max.
 */
final readonly class CostCap
{
    public function __construct(
        public string $prop,
        public int|float $max,
    ) {
    }
}
