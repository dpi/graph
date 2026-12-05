<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests\Double;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * A graph source with one edge, a -> b.
 *
 * Used by tests that only need a source to exist.
 */
#[Source\AsGraphSource(name: 'tiny')]
final class TinySource implements Source\GraphSourceInterface
{
    public function nodeCount(): int
    {
        return 2;
    }

    public function edgeCount(): int
    {
        return 1;
    }

    public function nodes(): Node\Nodes
    {
        return Node\Nodes::fromArray(['a' => [], 'b' => []]);
    }

    public function edges(): iterable
    {
        yield Edge\Edge::of(new Node\Node(Id\NodeId::of('a')), new Node\Node(Id\NodeId::of('b'))) => Props\EdgeProps::of();
    }

    public function paths(): iterable
    {
        yield from [];
    }

    public function pairs(int $count, int $hops): array
    {
        return array_fill(0, $count, new Source\Endpoints(Id\NodeId::of('a'), Id\NodeId::of('b')));
    }
}
