<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * Interface for common features of storage backends.
 */
interface GraphAdapterInterface extends Algorithm\AlgorithmProviderInterface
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
     * Returns an adapter for another namespace in the same storage.
     *
     * Each namespace contains a separate graph (see GraphNamespace). One namespace cannot read or change the graph in
     * another namespace.
     *
     * @param string|null $namespace
     *   null is the default namespace
     *
     * @throws \InvalidArgumentException
     *   when the adapter does not accept the namespace (acceptsNamespace())
     */
    #[\NoDiscard]
    public function withNamespace(?string $namespace): static;

    /**
     * Whether the adapter accepts the namespace name.
     *
     * Each storage has different rules for allowed characters and maximum length (see GraphNamespace).
     */
    public function acceptsNamespace(string $namespace): bool;

    /**
     * Lists the namespaces on the connection that have a schema or data, from any namespace.
     *
     * The list does not include the default namespace, because the default namespace always exists.
     *
     * @return list<string>
     *   sorted
     */
    public function namespaces(): array;

    /**
     * The property that stores the node id when a NodeId has no property.
     *
     * Defaults to StorageIds::DEFAULT_PROPERTY (`id`). Change with withIdProperty().
     */
    public function idProperty(): string;

    /**
     * Returns an adapter for the same graph that stores a NodeId with no property in $property.
     *
     * Stored nodes do not change. For example, after setting the id property to `uuid`, a node stored earlier with an
     * `id` property is read back with a NodeId whose property is `id`.
     *
     * @param string|null $property
     *   null means StorageIds::DEFAULT_PROPERTY
     *
     * @throws \InvalidArgumentException
     *   when $property is not a valid property name (StorageIds::assertIdProperty())
     */
    #[\NoDiscard]
    public function withIdProperty(?string $property): static;

    /**
     * Counts the nodes and edges.
     *
     * Both counts are zero when the namespace has no schema. Each count runs only when first read (see GraphCounts).
     *
     * @phpstan-impure the counts reflect the store at each call
     */
    public function counts(): GraphCounts;

    /**
     * Deletes all data and the schema of the namespace.
     *
     * Call ensureSchema() to use the namespace again.
     */
    public function drop(): void;

    /**
     * Creates or updates a node.
     *
     * $props are merged into the props of an existing node.
     */
    public function upsertNode(Id\NodeId $id, Props\NodePropsInterface $props): void;

    /**
     * Loads a node with props, or returns null when the node does not exist.
     */
    public function loadNode(Id\NodeId $id): ?Node\NodeWithProps;

    /**
     * Streams all nodes, in no particular order.
     *
     * The order is defined only when the criteria request a page (PagedCriteriaInterface). NodeQuery::of() reads any
     * criteria. An adapter runs as much of the criteria as the storage can, and checks the rest in PHP, so every
     * adapter supports all criteria.
     *
     * @template T of Node\NodeInterface = Node\NodeInterface
     *
     * @param Filter\Criteria\NodeCriteriaInterface<T>|null $criteria
     *   Provides optional filtering
     *
     * @return iterable<T, Props\NodePropsInterface>
     *   Every node returned is an instance of the criteria class (NodeCriteriaInterface::$class)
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
     *   True on success or false when the node does not exist
     *
     * @throws \InvalidArgumentException
     *   when a saved path goes through the node (delete the saved path first)
     */
    public function deleteNode(Id\NodeId $id): bool;

    /**
     * Creates or updates a directed edge.
     *
     * $props are merged into the props of an existing edge. Each (from, to) pair has at most one edge.
     *
     * @throws \InvalidArgumentException
     *   when either node being connected does not exist
     */
    public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface $props): void;

    /**
     * Streams every edge, in no particular order, keyed by the Edge (the joining nodes).
     *
     * The order is defined only when the criteria request a page (PagedCriteriaInterface). EdgeQuery::of() reads any
     * criteria. An adapter runs as much of the criteria as the storage can, and checks the rest in PHP, so every
     * adapter supports all criteria.
     *
     * When the criteria give start or end nodes, the adapter must use an index to find the edges of those nodes. The
     * Neighbours algorithm depends on this index.
     *
     * @return iterable<Edge\Edge, Props\EdgePropsInterface>
     *
     * @throws \InvalidArgumentException
     *   when the provided criteria is invalid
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
     * When the path id already exists, the new steps replace the old steps, and $props are merged into the old props.
     *
     * @param list<Id\NodeId> $nodeIds
     *   ids of existing nodes
     *
     * @throws \InvalidArgumentException
     *   when a node does not exist
     */
    public function savePath(Id\PathId $id, array $nodeIds, Props\Props $props): void;

    /**
     * Loads a saved path: the path props, plus the current props of the edges between the steps.
     */
    public function loadPath(Id\PathId $id): ?Traversal\SavedPath;

    /**
     * Streams all saved paths, in no particular order.
     *
     * @return iterable<Path\PathWithProps>
     */
    public function paths(): iterable;

    /**
     * Deletes a saved path by its ID, and the path steps.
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
     * - Merges the same way as upsertNode() and connect().
     * - Nodes load before edges, so an edge can use a node from the same call.
     * - The import is not atomic: after a failure, part of the data can already be saved.
     *
     * @param iterable<Id\NodeId, Props\NodePropsInterface> $nodes
     *   id => props
     * @param iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *   edge => props
     *
     * @throws \InvalidArgumentException
     *   on an edge to an unknown node
     */
    public function import(iterable $nodes, iterable $edges): void;
}
