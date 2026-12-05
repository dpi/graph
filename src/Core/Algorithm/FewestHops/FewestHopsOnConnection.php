<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\FewestHops;

use Dpi\Graph\Traversal;

/**
 * Adds the store connection name to each found path (Path::withConnection()).
 */
final readonly class FewestHopsOnConnection implements FewestHops
{
    public function __construct(
        private FewestHops $algorithm,
        private string $connection,
    ) {
    }

    public function find(FewestHopsQuery $query): ?Traversal\Path
    {
        return $this->algorithm->find($query)?->withConnection($this->connection);
    }
}
