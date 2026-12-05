<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bench\Operations;

use Dpi\Graph\Algorithm;

final class SelectOperations extends StoreOperations
{
    public function nodes(): int
    {
        $count = 0;
        foreach ($this->graph->nodes() as $_) {
            ++$count;
        }

        return $count;
    }

    public function edges(): int
    {
        $count = 0;
        foreach ($this->graph->edges() as $_) {
            ++$count;
        }

        return $count;
    }

    public function scanNodesVerbatim(): int
    {
        $count = 0;
        foreach ($this->graph->nodes() as $props) {
            if (true === $props['closed']) {
                ++$count;
            }
        }

        return $count;
    }

    public function scanNodesText(): int
    {
        $count = 0;
        foreach ($this->graph->nodes() as $props) {
            if (is_string($props['name']) && str_starts_with($props['name'], 'Node 99')) {
                ++$count;
            }
        }

        return $count;
    }

    public function scanEdgesVerbatim(): int
    {
        $count = 0;
        foreach ($this->graph->edges() as $props) {
            if (true === ($props['toll'] ?? null)) {
                ++$count;
            }
        }

        return $count;
    }

    public function scanEdgesNarrow(): int
    {
        $count = 0;
        foreach ($this->graph->edges() as $props) {
            if (true === ($props['toll'] ?? null) && is_int($props['minutes'] ?? null) && $props['minutes'] < 5) {
                ++$count;
            }
        }

        return $count;
    }

    public function loadNodesOneByOne(): int
    {
        $count = 0;
        foreach ($this->ids() as $id) {
            if (null !== $this->graph->loadNode($id)) {
                ++$count;
            }
        }

        return $count;
    }

    public function edgesOfOneByOne(): int
    {
        $count = 0;
        foreach ($this->ids() as $id) {
            $count += count($this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
                ids: $id,
            )));
        }

        return $count;
    }
}
