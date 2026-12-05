<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * Combines manifests into one graph to load, in a single pass.
 *
 * The nodes() and edges() of a ManifestSourceInterface come from Manifests.
 *
 * A node is yielded when first seen, and again at the end when later manifests
 * add origins or properties. Edges are yielded after all manifests are read.
 *
 * @internal
 */
final class Manifests
{
    /**
     * @var Id\IdMap<Id\NodeId, array<string, true>>
     *   the stored origins of each yielded node
     */
    private Id\IdMap $origins;

    /**
     * Yielded nodes that later manifests change with another origin or other
     * properties, with the later data.
     */
    private Node\Nodes $again;

    /**
     * @var Id\IdMap<Id\NodeId, string>
     *   a hash of the properties of each node, from the first yield
     */
    private Id\IdMap $hashes;

    /**
     * @var Id\IdMap<Edge\Edge, array{0: Props\EdgePropsInterface, 1: array<string, true>}>
     *   the properties and origins of each edge
     */
    private Id\IdMap $edges;

    private bool $read = false;

    /**
     * @param iterable<Manifest> $manifests
     */
    public function __construct(
        private readonly iterable $manifests,
        private readonly PropsMergeInterface $propsMerge = new LastWins(),
    ) {
        $this->origins = new Id\IdMap();
        $this->again = new Node\Nodes();
        $this->hashes = new Id\IdMap();
        $this->edges = new Id\IdMap();
    }

    /**
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     *
     * @throws \LogicException
     *   when the nodes are already read
     */
    public function nodes(): \Generator
    {
        if ($this->read) {
            throw new \LogicException('The manifests are read once');
        }
        $this->read = true;

        foreach ($this->manifests as $manifest) {
            $origin = $manifest->origin->value;
            foreach ($manifest->nodes() as $node => $props) {
                $id = $node->id();
                $origins = $this->origins->get($id);
                if (null === $origins) {
                    $this->origins[$id] = [$origin => true];
                    $this->hashes[$id] = $props->hash();

                    yield $node => $props->withOrigins([$origin]);
                    continue;
                }
                // The same node from the same origin again (one origin over
                // several manifests), with the same properties, changes
                // nothing.
                if (isset($origins[$origin]) && !isset($this->again[$id]) && $props->hash() === $this->hashes[$id]) {
                    continue;
                }
                $origins[$origin] = true;
                $this->origins[$id] = $origins;
                $this->again[$node] = $this->propsMerge->node($this->again[$id] ?? Props\NodeProps::of(), $props);
            }
            foreach ($manifest->edges() as $id => $props) {
                $edge = $this->edges->get($id);
                if (null === $edge) {
                    $this->edges[$id] = [$props, [$origin => true]];
                } else {
                    $edge[1][$origin] = true;
                    $this->edges[$id] = [$this->propsMerge->edge($edge[0], $props), $edge[1]];
                }
            }
        }

        $again = $this->again;
        $this->again = new Node\Nodes();
        foreach ($again as $node => $props) {
            yield $node => $props->withOrigins($this->originsOf($node->id()));
        }
    }

    /**
     * Yields the edges after nodes() runs.
     *
     * When nodes() has not run yet, edges() runs nodes() first.
     *
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     */
    public function edges(): \Generator
    {
        if (!$this->read) {
            foreach ($this->nodes() as $_) {
                // nodes() reads the manifests, and the manifests have the
                // edges.
            }
        }
        foreach ($this->edges as $id => [$props, $origins]) {
            if (isset($this->origins[$id->from->id()], $this->origins[$id->to->id()])) {
                yield $id => $props->withOrigins(array_map(strval(...), array_keys($origins)));
            }
        }
    }

    /**
     * Whether any manifest read so far has the node.
     */
    public function has(Id\NodeId $id): bool
    {
        return isset($this->origins[$id]);
    }

    /**
     * The node origins, from the manifests read so far.
     *
     * @return list<string>
     */
    public function originsOf(Id\NodeId $id): array
    {
        return array_keys($this->origins->get($id, []))
            |> (static fn (array $keys): array => array_map(strval(...), $keys))
            |> Origins::sorted(...);
    }

    /**
     * The maximum number of edges from the manifests read so far.
     *
     * Edges to nodes that are in no manifest are skipped, so the final count
     * can be lower.
     */
    public function edgeCount(): int
    {
        return count($this->edges);
    }
}
