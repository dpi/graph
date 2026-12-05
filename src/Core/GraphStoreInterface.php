<?php

declare(strict_types=1);

namespace Dpi\Graph;

use Dpi\Graph\Edge\Edges;
use Dpi\Graph\Node\Nodes;
use Dpi\Graph\Props\EdgeProps;
use Dpi\Graph\Props\NodeProps;

interface GraphStoreInterface extends Algorithm\AlgorithmProviderInterface
{
    /**
     * Creates the indexes and tables.
     *
     * Safe to call more than once.
     */
    public function ensureSchema(): void;

    /**
     * Deletes all data and keeps the schema.
     */
    public function reset(): void;

    /**
     * Creates or updates a node.
     *
     * @param Props\NodePropsInterface|array<string, mixed> $props
     *   an array is converted to a NodeProps
     */
    public function upsertNode(Id\NodeId $id, Props\NodePropsInterface|array $props = []): void;

    /**
     * Loads a node with props, or returns null when the node does not exist.
     */
    public function loadNode(Id\NodeId $id): ?Node\NodeWithProps;

    /**
     * Streams all nodes, in no particular order.
     *
     * @template T of Node\NodeInterface = Node\NodeInterface
     *
     * @param Filter\Criteria\NodeCriteriaInterface<T>|null $criteria
     *   Provides optional filtering
     *
     * @return iterable<T, Props\NodePropsInterface>
     *   The T template allows typehinting nodes by a certain class. The criteria class/adapter must still
     *   implement this itself. On NodeCriteria::$class for example.
     *
     * @throws \InvalidArgumentException
     *   when the provided criteria is invalid
     * @throws \UnexpectedValueException
     *   when the node factory builds a node that is not an instance of the criteria class
     */
    public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable;

    /**
     * Deletes a node and all edges to or from the node.
     *
     * @return bool
     *    True on success or false when the node does not exist
     *
     * @throws \InvalidArgumentException
     *   when a saved path goes through the node (delete the saved path first)
     */
    public function deleteNode(Id\NodeId $id): bool;

    /**
     * Creates or updates a directed edge.
     *
     * Note: the `from` and `to` props are reserved (EdgeProps::RESERVED).
     *
     * @param Props\EdgePropsInterface|array<string, mixed> $props
     *   an array becomes an EdgeProps
     *
     * @throws \InvalidArgumentException
     *   when either node being connection does not exist
     */
    public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface|array $props = []): void;

    /**
     * Streams every edge, in no particular order, keyed by the Edge (the joining nodes).
     *
     * $criteria can narrow the edges by props, ids, start and end nodes, Conditions and text matches,
     * and can set a limit, or a page in order of start node then end node.
     *
     * @return iterable<Edge\Edge, Props\EdgePropsInterface>
     *
     * @throws \InvalidArgumentException for criteria invalid
     */
    public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable;

    /**
     * Deletes the edge from $from to $to.
     *
     * The nodes remain untouched.
     *
     * @return bool
     *   false when the edge does not exist
     */
    public function disconnect(Id\NodeId $from, Id\NodeId $to): bool;

    /**
     * Saves an ordered list of nodes as a path with props.
     *
     * The `id` property is reserved.
     * When the path id already exists, the new steps replace the old steps.
     *
     * @param iterable<Id\NodeId> $nodeIds
     *   at least two ids of existing nodes
     * @param Props\Props|array<string, mixed> $props
     *   an array becomes Props
     *
     * @throws \InvalidArgumentException
     */
    public function savePath(Id\PathId $id, iterable $nodeIds, Props\Props|array $props = []): void;

    /**
     * Loads a saved path: the path props, plus the current props of the edges between the steps.
     */
    public function loadPath(Id\PathId $id): ?Traversal\SavedPath;

    /**
     * Streams all saved paths, in no particular order.
     *
     * Paths::of() can collect the paths into a list.
     *
     * @return iterable<Path\PathWithProps>
     */
    public function paths(): iterable;

    /**
     * Deletes a saved path by its ID.
     *
     * Nodes and edges remain untouched.
     *
     * @return bool
     *   Returns false when the path does not exist
     */
    public function deletePath(Id\PathId $id): bool;

    /**
     * Loads many nodes and edges at once.
     *
     * - Merges and validates the same way as upsertNode() and connect().
     * - A duplicate node or edge is merged, and the last copy wins.
     * - Nodes load before edges, so an edge can use a node from the same call.
     * - The import is not atomic: after a failure, part of the data can already be saved.
     *
     * @param iterable<Node\NodeInterface, Props\NodePropsInterface> $nodes
     *   a Nodes, or the nodes() of a source
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *   an Edges, or the edges() of a source
     *
     * @throws \InvalidArgumentException
     *   on invalid props, or on an edge to an unknown node
     */
    public function import(iterable $nodes, iterable $edges = []): void;

    /**
     * For profiling: the cost of the last path query (the time to read the graph, the graph size, and whether the cache
     * was used). Returns null when the storage does not report costs.
     *
     * @phpstan-impure each search changes the figures
     *
     * @return Profile\GraphLoad|null
     *     Returns null when the storage is incapable of reporting figures (does not implement LoadReporterInterface)
     */
    public function lastLoad(): ?Profile\GraphLoad;
}
