<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Reachable;

use Dpi\Graph\Traversal;

/**
 * Adds the store connection name to the result
 * (ReachableResult::withConnection()).
 */
final readonly class ReachableOnConnection implements Reachable
{
    public function __construct(
        private Reachable $algorithm,
        private string $connection,
    ) {
    }

    public function find(ReachableQuery $query): Traversal\ReachableResult
    {
        return $this->algorithm->find($query)->withConnection($this->connection);
    }
}
