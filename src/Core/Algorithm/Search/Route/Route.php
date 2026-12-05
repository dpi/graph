<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Route;

/**
 * A found path as node ids in order, before the node data is loaded.
 */
final readonly class Route
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        public array $ids,
        public ?float $weight = null,
        public ?float $cost = null,
    ) {
    }
}
