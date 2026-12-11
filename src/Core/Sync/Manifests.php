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
     * Separates the two node keys in an edge key.
     *
     * A node key has no two NUL bytes in a row: a property name is never empty.
     */
    private const EDGE_SEPARATOR = "\0\0";

    /**
     * @var array<string, string|array<string, true>>
     *   the origins of each yielded node, by node key (key()): one origin as a
     *   string, or several origins as the keys of an array
     */
    private array $origins = [];

    /**
     * Yielded nodes that later manifests change with another origin or other
     * properties, with the later data.
     */
    private Node\Nodes $again;

    /**
     * @var array<string, string>
     *   a hash of the properties of each node, from the first yield, by node
     *   key
     */
    private array $hashes = [];

    /**
     * @var array<string, array{0: Props\EdgePropsInterface, 1: string|array<string, true>}>
     *   the properties and origins of each edge, by edge key (edgeKey())
     */
    private array $edges = [];

    private bool $read = false;

    /**
     * Whether edges() has yielded every edge, and release() has run.
     */
    private bool $released = false;

    /**
     * @var array<string, true>
     *   the node keys, once released
     */
    private array $nodeKeys = [];

    /**
     * @var int<0, max>
     *   the number of edges, once released
     */
    private int $edgeTotal = 0;

    /**
     * @param iterable<Manifest> $manifests
     */
    public function __construct(
        private readonly iterable $manifests,
        private readonly PropsMergeInterface $propsMerge = new LastWins(),
    ) {
        $this->again = new Node\Nodes();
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
                $key = self::key($id);
                $origins = $this->origins[$key] ?? null;
                if (null === $origins) {
                    $this->origins[$key] = $origin;
                    $this->hashes[$key] = $props->hash();

                    yield $node => $props->withOrigins([$origin]);
                    continue;
                }
                // The same node from the same origin again (one origin over
                // several manifests), with the same properties, changes
                // nothing.
                if (self::hasOrigin($origins, $origin) && !isset($this->again[$id]) && $props->hash() === $this->hashes[$key]) {
                    continue;
                }
                $this->origins[$key] = self::addOrigin($origins, $origin);
                $this->again[$node] = $this->propsMerge->node($this->again[$id] ?? Props\NodeProps::of(), $props);
            }
            foreach ($manifest->edges() as $id => $props) {
                $key = self::edgeKey($id);
                $edge = $this->edges[$key] ?? null;
                $this->edges[$key] = null === $edge
                    ? [$props, $origin]
                    : [$this->propsMerge->edge($edge[0], $props), self::addOrigin($edge[1], $origin)];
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
     * When nodes() has not run yet, edges() runs nodes() first. Once every edge
     * is yielded, the origins and edges are released (released()).
     *
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     *
     * @throws \LogicException
     *   when the edges are already released
     */
    public function edges(): \Generator
    {
        if ($this->released) {
            throw new \LogicException('The edges are released once every edge is read');
        }
        if (!$this->read) {
            foreach ($this->nodes() as $_) {
                // nodes() reads the manifests, and the manifests have the
                // edges.
            }
        }
        foreach ($this->edges as $key => [$props, $origins]) {
            [$from, $to] = explode(self::EDGE_SEPARATOR, (string) $key, 2);
            if (isset($this->origins[$from], $this->origins[$to])) {
                $edge = Edge\Edge::of(new Node\Node(self::nodeId($from)), new Node\Node(self::nodeId($to)));

                yield $edge => $props->withOrigins(self::originList($origins));
            }
        }
        $this->release();
    }

    /**
     * Drops the origins, hashes and edges once every edge is yielded.
     *
     * The node keys and the edge count are kept for has() and edgeCount().
     */
    private function release(): void
    {
        $this->edgeTotal = count($this->edges);
        $this->released = true;
        $this->hashes = [];
        $this->nodeKeys = array_fill_keys(array_map(strval(...), array_keys($this->origins)), true);
        $this->origins = [];
        $this->edges = [];
    }

    /**
     * Checks whether edges() has yielded every edge and released the edges.
     */
    public function released(): bool
    {
        return $this->released;
    }

    /**
     * Whether any manifest read so far has the node.
     */
    public function has(Id\NodeId $id): bool
    {
        $key = self::key($id);

        return $this->released ? isset($this->nodeKeys[$key]) : isset($this->origins[$key]);
    }

    /**
     * The node origins, from the manifests read so far.
     *
     * @return list<string>
     */
    public function originsOf(Id\NodeId $id): array
    {
        if ($this->released) {
            throw new \LogicException('The origins are released once every edge is read');
        }
        $origins = $this->origins[self::key($id)] ?? [];

        return self::originList($origins)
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
        return $this->released ? $this->edgeTotal : count($this->edges);
    }

    /**
     * Gets the key of a node id.
     *
     * The key is the value, or `\0{property}\0{value}` when the id has a
     * property.
     */
    private static function key(Id\NodeId $id): string
    {
        return null === $id->property ? $id->value : "\0{$id->property}\0{$id->value}";
    }

    /**
     * Gets the node id of a node key (key()).
     */
    private static function nodeId(string $key): Id\NodeId
    {
        if (!str_starts_with($key, "\0")) {
            return Id\NodeId::of($key);
        }
        [, $property, $value] = explode("\0", $key, 3);

        return Id\NodeId::of($value, $property);
    }

    /**
     * Gets the key of an edge: the node keys of both ends.
     */
    private static function edgeKey(Edge\Edge $edge): string
    {
        return self::key($edge->from->id()) . self::EDGE_SEPARATOR . self::key($edge->to->id());
    }

    /**
     * Checks whether the origins contain an origin.
     *
     * @param string|array<string, true> $origins
     */
    private static function hasOrigin(string|array $origins, string $origin): bool
    {
        return is_string($origins) ? $origins === $origin : isset($origins[$origin]);
    }

    /**
     * Adds an origin, turning one origin into an array of origins.
     *
     * @param string|array<string, true> $origins
     *
     * @return string|array<string, true>
     */
    private static function addOrigin(string|array $origins, string $origin): string|array
    {
        if (is_string($origins)) {
            return $origins === $origin ? $origins : [$origins => true, $origin => true];
        }
        $origins[$origin] = true;

        return $origins;
    }

    /**
     * Gets the origins as a list.
     *
     * @param string|array<string, true> $origins
     *
     * @return list<string>
     */
    private static function originList(string|array $origins): array
    {
        return is_string($origins) ? [$origins] : array_map(strval(...), array_keys($origins));
    }
}
