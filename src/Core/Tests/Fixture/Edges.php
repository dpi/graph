<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * Builds test edges from node id strings.
 */
final class Edges
{
    /**
     * Yields each edge keyed by Edge, like a source.
     *
     * A duplicate edge is yielded twice.
     *
     * @param iterable<array{0: int|string, 1: int|string, 2?: array<string,mixed>}> $edges
     *   [from, to, props]
     *
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     */
    public static function of(iterable $edges): \Generator
    {
        foreach ($edges as $edge) {
            yield Edge\Edge::of(new Node\Node(Id\NodeId::of($edge[0])), new Node\Node(Id\NodeId::of($edge[1]))) => Props\EdgeProps::of($edge[2] ?? []);
        }
    }

    /**
     * Converts edges into [from, to, properties] rows of strings, for
     * comparison.
     *
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return list<array{0: string, 1: string, 2: array<string,mixed>}>
     */
    public static function values(iterable $edges): array
    {
        $list = [];
        foreach ($edges as $edge => $props) {
            $list[] = [$edge->from->id()->value, $edge->to->id()->value, $props->toArray()];
        }

        return $list;
    }
}
