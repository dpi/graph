<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

use Dpi\Graph\Traversal;

/**
 * Adds the store connection name to each found path (Path::withConnection()).
 */
final readonly class CheapestPathsOnConnection implements CheapestPaths
{
    public function __construct(
        private CheapestPaths $algorithm,
        private string $connection,
    ) {
    }

    public function find(CheapestPathsQuery $query): array
    {
        return array_map(fn (Traversal\Path $path): Traversal\Path => $path->withConnection($this->connection), $this->algorithm->find($query));
    }
}
