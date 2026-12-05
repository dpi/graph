<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph;

use Dpi\Graph\Traversal\Path;
use Dpi\Graph\Traversal\ReachableResult;

/**
 * The default graph store when code needs to ask the "default" service/graph.
 *
 * When given a connection name, the store adds the connection name to each search result (Path, SavedPath,
 * ReachableResult).
 */
final class AdapterGraphStore implements GraphStoreInterface
{
    /**
     * @param string|null $connection
     *   the adapter connection name, if any
     */
    public function __construct(
        public readonly Adapter\GraphAdapterInterface $adapter,
        public readonly ?string $connection = null,
    ) {
    }

    public function ensureSchema(): void
    {
        $this->adapter->ensureSchema();
    }

    public function reset(): void
    {
        $this->adapter->reset();
    }

    /**
     * Returns a store for another namespace in the same storage (see GraphAdapterInterface::withNamespace()).
     */
    #[\NoDiscard]
    public function withNamespace(?string $namespace): self
    {
        return new self($this->adapter->withNamespace($namespace), $this->connection);
    }

    /**
     * Deletes all data and the schema of the namespace.
     */
    public function drop(): void
    {
        $this->adapter->drop();
    }

    public function upsertNode(Id\NodeId $id, Props\NodePropsInterface $props): void
    {
        $this->adapter->upsertNode($id, $this->nodeProps($id, $props));
    }

    public function loadNode(Id\NodeId $id): ?Node\NodeWithProps
    {
        return $this->adapter->loadNode($id);
    }

    public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable
    {
        Adapter\Query\NodeQuery::of($criteria, $this->storageIds());

        return $this->adapter->nodes($criteria);
    }

    public function deleteNode(Id\NodeId $id): bool
    {
        return $this->adapter->deleteNode($id);
    }

    public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface $props): void
    {
        $this->adapter->connect($from, $to, $props);
    }

    public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable
    {
        Adapter\Query\EdgeQuery::of($criteria, $this->storageIds(), new Props\PropsFactory());

        return $this->adapter->edges($criteria);
    }

    public function disconnect(Id\NodeId $from, Id\NodeId $to): bool
    {
        return $this->adapter->disconnect($from, $to);
    }

    public function savePath(Id\PathId $id, iterable $nodeIds, ?Props\Props $props = null): void
    {
        $props ??= Props\Props::of();
        $props->assertNotReserved('id');
        $nodeIds = iterator_to_array($nodeIds, false);
        if (count($nodeIds) < 2) {
            throw new \InvalidArgumentException('A path needs at least two nodes');
        }

        $this->adapter->savePath($id, $nodeIds, $props);
    }

    public function loadPath(Id\PathId $id): ?Traversal\SavedPath
    {
        return $this->adapter->loadPath($id)?->withConnection($this->connection);
    }

    public function paths(): iterable
    {
        return $this->adapter->paths();
    }

    public function deletePath(Id\PathId $id): bool
    {
        return $this->adapter->deletePath($id);
    }

    public function import(iterable $nodes, iterable $edges = []): void
    {
        $this->adapter->import(
            (function () use ($nodes): \Generator {
                foreach ($nodes as $node => $props) {
                    yield $node->id() => $this->nodeProps($node->id(), $props);
                }
            })(),
            $edges,
        );
    }

    /**
     * @template T of Algorithm\Algorithm
     *
     * @param class-string<T> $algorithm
     *
     * @return T
     */
    public function algorithm(string $algorithm): Algorithm\Algorithm
    {
        $service = $this->adapter->algorithm($algorithm);
        if (null === $this->connection) {
            return $service;
        }

        /** @var T $named */
        $named = match (true) {
            Algorithm\FewestHops\FewestHops::class === $algorithm && $service instanceof Algorithm\FewestHops\FewestHops => new Algorithm\FewestHops\FewestHopsOnConnection($service, $this->connection),
            Algorithm\CheapestPaths\CheapestPaths::class === $algorithm && $service instanceof Algorithm\CheapestPaths\CheapestPaths => new Algorithm\CheapestPaths\CheapestPathsOnConnection($service, $this->connection),
            Algorithm\Reachable\Reachable::class === $algorithm && $service instanceof Algorithm\Reachable\Reachable => new Algorithm\Reachable\ReachableOnConnection($service, $this->connection),
            default => $service,
        };

        return $named;
    }

    public function supports(string $algorithm): bool
    {
        return $this->adapter->supports($algorithm);
    }

    public function lastLoad(): ?Profile\GraphLoad
    {
        return $this->adapter instanceof Adapter\Profile\LoadReporterInterface ? $this->adapter->lastLoad() : null;
    }

    /**
     * Returns the node props to store.
     *
     * The props include the id property with the id value, except when the id
     * property is StorageIds::DEFAULT_PROPERTY.
     *
     * @throws \InvalidArgumentException
     *   when $props has the id property with a different value, or when the id property cannot hold an id
     */
    private function nodeProps(Id\NodeId $id, Props\NodePropsInterface $props): Props\NodePropsInterface
    {
        $property = $id->property ?? $this->adapter->idProperty();
        Adapter\Storage\StorageIds::assertIdProperty($property);
        if ($props->has($property) && $props[$property] !== $id->value) {
            throw new \InvalidArgumentException(sprintf("Property '%s' is the node's id, '%s', not %s", $property, $id->value, var_export($props[$property], true)));
        }

        return match (true) {
            Adapter\Storage\StorageIds::DEFAULT_PROPERTY === $property => $props->has($property) ? $props->without($property) : $props,
            $props->has($property) => $props,
            default => $props->with([$property => $id->value]),
        };
    }

    private function storageIds(): Adapter\Storage\StorageIds
    {
        return new Adapter\Storage\StorageIds($this->adapter->idProperty());
    }
}
