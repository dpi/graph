<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\Bench;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * A repeatable generated graph for benchmarks.
 *
 * Node `N<i>` has `degree` edges to nodes within `window` positions, so edges
 * connect nearby nodes, like a transport network.
 *
 * Each edge comes from a hash of (seed, node, k), so the graph is the same on every run and backend.
 */
#[Source\AsGraphSource(
    name: 'generated',
    label: 'Generated graph',
    description: 'A synthetic graph of any size, for benchmarks.',
)]
final class GraphGenerator implements Source\GraphSourceInterface
{
    public function __construct(
        public readonly int $nodes = 10000,
        public readonly int $degree = 4,
        public readonly int $seed = 1,
        public readonly int $window = 50,
    ) {
        if ($nodes < 2 || $degree < 1 || $window < 1) {
            throw new \InvalidArgumentException('Need nodes >= 2, degree >= 1, window >= 1');
        }
    }

    public function nodeCount(): int
    {
        return $this->nodes;
    }

    public function edgeCount(): int
    {
        return $this->nodes * $this->degree;
    }

    public function paths(): iterable
    {
        yield from [];
    }

    public function id(int $i): Id\NodeId
    {
        return Id\NodeId::of('N' . $i);
    }

    /**
     * @return \Generator<Node\Node, Props\NodePropsInterface>
     */
    public function nodes(): \Generator
    {
        for ($i = 0; $i < $this->nodes; $i++) {
            yield new Node\Node($this->id($i)) => Props\NodeProps::of(['name' => "Node {$i}", 'closed' => 0 === $this->hash('c', $i, 0) % 50]);
        }
    }

    /**
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     */
    public function edges(): \Generator
    {
        for ($i = 0; $i < $this->nodes; $i++) {
            for ($k = 0; $k < $this->degree; $k++) {
                $to = $this->neighbour($i, $k);
                $km = 1 + $this->hash('d', $i, $k) % 9900 / 100;
                yield Edge\Edge::of(new Node\Node($this->id($i)), new Node\Node($this->id($to))) => Props\EdgeProps::of([
                    'distanceKm' => round($km, 2),
                    'minutes' => (int) ($km * 0.9) + 1,
                    'toll' => 0 === $this->hash('t', $i, $k) % 20,
                    'open' => 1 !== $this->hash('o', $i, $k) % 20,
                ]);
            }
        }
    }

    public function neighbour(int $i, int $k): int
    {
        $offset = $this->hash('n', $i, $k) % (2 * $this->window) - $this->window;
        // Skip offset 0, so an edge never connects a node to the same node.
        $offset = $offset >= 0 ? $offset + 1 : $offset;

        return (($i + $offset) % $this->nodes + $this->nodes) % $this->nodes;
    }

    /**
     * Start and end pairs, each connected by a random walk of $hops edges. So a
     * path of at most $hops hops exists between each pair (without filters).
     *
     * @return list<Source\Endpoints>
     */
    public function pairs(int $count, int $hops): array
    {
        $random = new Randomizer(new Xoshiro256StarStar(hash('sha256', "pairs:{$this->seed}", true)));
        $pairs = [];
        while (count($pairs) < $count) {
            $from = $at = $random->getInt(0, $this->nodes - 1);
            for ($h = 0; $h < $hops; $h++) {
                $at = $this->neighbour($at, $random->getInt(0, $this->degree - 1));
            }
            if ($at !== $from) {
                $pairs[] = new Source\Endpoints($this->id($from), $this->id($at));
            }
        }

        return $pairs;
    }

    private function hash(string $kind, int $i, int $k): int
    {
        return crc32("{$this->seed}:{$kind}:{$i}:{$k}");
    }
}
