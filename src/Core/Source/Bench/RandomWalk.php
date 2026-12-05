<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Bench;

use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Picks start and end nodes for benchmark route searches.
 *
 * A random walk joins each pair, so a path exists between the two nodes.
 *
 * @internal
 */
final class RandomWalk
{
    /**
     * Each walk starts at a random node with an edge, and takes up to $hops
     * steps.
     *
     * A walk stops early at a node with no outgoing edge. When a walk ends at
     * the start node, the walk runs again.
     *
     * @param array<array-key, list<string>> $out
     *   id => ids of the target nodes
     *
     * @return list<Source\Endpoints>
     */
    public static function pairs(array $out, int $seed, int $count, int $hops): array
    {
        $sources = array_map('strval', array_keys($out));
        if ([] === $sources) {
            throw new \InvalidArgumentException('The graph has no edges to walk');
        }

        $random = new Randomizer(new Xoshiro256StarStar(hash('sha256', "pairs:{$seed}", true)));
        $pairs = [];
        for ($attempts = 0; count($pairs) < $count; $attempts++) {
            if ($attempts > $count * 1000) {
                throw new \InvalidArgumentException('Cannot find node pairs joined by a walk: the graph has too few edges');
            }

            $from = $at = $sources[$random->getInt(0, count($sources) - 1)];
            for ($h = 0; $h < $hops && isset($out[$at]); $h++) {
                $at = $out[$at][$random->getInt(0, count($out[$at]) - 1)];
            }
            if ($at !== $from) {
                $pairs[] = new Source\Endpoints(Id\NodeId::of($from), Id\NodeId::of($at));
            }
        }

        return $pairs;
    }
}
