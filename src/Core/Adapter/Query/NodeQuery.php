<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Query;

use Dpi\Graph\Adapter;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * Node criteria in a form that any adapter can read, for any criteria class.
 *
 * - Converts ids to qualified ids
 * - Collects the property tests, edge tests and node class.
 * - Reads only the feature interfaces that the criteria class implements.
 *
 * When an adapter cannot test nodes in storage, select() tests and pages in PHP.
 *
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 */
final readonly class NodeQuery
{
    /**
     * The number of nodes that select() reads edges for at once.
     */
    private const EDGE_CHUNK = 500;

    /**
     * @param list<string>|null $ids
     *   qualified ids
     * @param positive-int|null $limit
     * @param int<0, max>|null $offset
     *   null for no order
     * @param list<Filter\EdgeExists> $edges
     * @param class-string<T>|null $class
     *   the required node class, or null for any class
     */
    private function __construct(
        public ?array $ids,
        public PropTests $tests,
        public ?int $limit,
        public ?int $offset,
        public array $edges,
        public ?string $class,
        private Adapter\Storage\StorageIds $storageIds,
    ) {
    }

    /**
     * @template C of Node\NodeInterface
     *
     * @param Filter\Criteria\NodeCriteriaInterface<C>|null $criteria
     * @param Adapter\Storage\StorageIds $storageIds
     *   the adapter StorageIds
     *
     * @return self<C>
     *
     * @throws \InvalidArgumentException
     *   on an invalid property name, a limit under 1, or an offset under 0
     */
    public static function of(?Filter\Criteria\NodeCriteriaInterface $criteria, Adapter\Storage\StorageIds $storageIds): self
    {
        [$limit, $offset] = PropTests::page($criteria);
        $ids = $criteria instanceof Filter\Criteria\NodeIdCriteriaInterface ? $criteria->ids : null;

        return new self(
            ids: null === $ids ? null : $storageIds->qualifiedList(...$ids)
                |> array_unique(...)
                |> array_values(...),
            tests: PropTests::of($criteria),
            limit: $limit,
            offset: $offset,
            edges: $criteria instanceof Filter\Criteria\EdgeExistsCriteriaInterface ? $criteria->edges : [],
            class: $criteria?->class,
            storageIds: $storageIds,
        );
    }

    /**
     * Whether the nodes must be sorted by qualified id.
     */
    public function ordered(): bool
    {
        return null !== $this->offset;
    }

    /**
     * Whether the storage should apply the offset and limit. True when there is an offset or limit, and no property
     * test or edge test.
     */
    public function pagedInStorage(): bool
    {
        return !$this->tests->any() && [] === $this->edges && (null !== $this->limit || $this->offset > 0);
    }

    /**
     * Whether select() must filter the rows: a test, or an offset or limit (unless $paged says the storage already
     * applied the offset and limit). When false, an adapter can return the rows unchanged.
     */
    public function selects(bool $paged = false): bool
    {
        return $this->tests->any() || [] !== $this->edges || (!$paged && ($this->offset > 0 || null !== $this->limit));
    }

    /**
     * Sorts $ids in byte order when ordered() is true. Otherwise returns $ids unchanged.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public function sort(array $ids): array
    {
        if ($this->ordered()) {
            usort($ids, strcmp(...));
        }

        return $ids;
    }

    /**
     * Whether a node passes the property tests. The tests also see the id as a property, under the id property name
     * (StorageIds::idProps()), like PathFilter node conditions.
     *
     * @param string $id
     *   a qualified id
     * @param array<string,mixed> $props
     */
    public function matches(string $id, array $props): bool
    {
        return $this->tests->matches([...$props, ...Adapter\Storage\StorageIds::idProps($id)]);
    }

    /**
     * Yields the rows that match() and pass the edge tests, after the offset and up to the limit. When ordered() is
     * true, $rows must be sorted by id. $rows must have only the requested ids. With $paged, the storage already
     * applied the offset and limit (pagedInStorage()).
     *
     * select() reads edges with $edges (the adapter edges() method), one chunk of matching nodes at a time. For each
     * edge test, select() reads the chunk edges (in or out) that match the test conditions.
     *
     * @param iterable<array-key, array<string,mixed>> $rows
     *   qualified id => properties
     * @param (\Closure(Filter\Criteria\EdgeCriteriaInterface): iterable<Edge\Edge, Props\EdgePropsInterface>)|null $edges
     *   required when there are edge tests
     *
     * @return \Generator<string, array<string,mixed>>
     */
    public function select(iterable $rows, bool $paged = false, ?\Closure $edges = null): \Generator
    {
        $skip = $paged ? 0 : $this->offset ?? 0;
        $left = $paged ? null : $this->limit;
        if (!$this->selects($paged)) {
            // Nothing to filter: yield every row.
            foreach ($rows as $id => $props) {
                yield (string) $id => $props;
            }

            return;
        }
        $matching = (function () use ($rows): \Generator {
            foreach ($rows as $id => $props) {
                // PHP turns a numeric array key into an int.
                $id = (string) $id;
                if ($this->matches($id, $props)) {
                    yield $id => $props;
                }
            }
        })();
        if ([] !== $this->edges) {
            $matching = $this->withEdges($matching, $edges ?? throw new \LogicException('Tests of edges need the edges read'));
        }
        foreach ($matching as $id => $props) {
            if ($skip > 0) {
                --$skip;
                continue;
            }

            yield $id => $props;

            if (null !== $left && 0 === --$left) {
                return;
            }
        }
    }

    /**
     * Yields the rows with edges that pass every edge test, in the order of $rows. Rows are processed in chunks. Each
     * test reads edges only for the chunk nodes that passed the earlier tests.
     *
     * @param iterable<string, array<string,mixed>> $rows
     * @param \Closure(Filter\Criteria\EdgeCriteriaInterface): iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return \Generator<string, array<string,mixed>>
     */
    private function withEdges(iterable $rows, \Closure $edges): \Generator
    {
        $chunk = [];
        foreach ($rows as $id => $props) {
            $chunk[$id] = $props;
            if (self::EDGE_CHUNK === \count($chunk)) {
                foreach ($this->passing($chunk, $edges) as $passed => $passedProps) {
                    // PHP turns a numeric array key into an int.
                    yield (string) $passed => $passedProps;
                }
                $chunk = [];
            }
        }
        if ([] !== $chunk) {
            foreach ($this->passing($chunk, $edges) as $passed => $passedProps) {
                yield (string) $passed => $passedProps;
            }
        }
    }

    /**
     * @param non-empty-array<array-key, array<string,mixed>> $chunk
     *   id => properties
     * @param \Closure(Filter\Criteria\EdgeCriteriaInterface): iterable<Edge\Edge, Props\EdgePropsInterface> $edges
     *
     * @return array<array-key, array<string,mixed>>
     *   the rows of $chunk with edges that pass every test
     */
    private function passing(array $chunk, \Closure $edges): array
    {
        foreach ($this->edges as $test) {
            if ([] === $chunk) {
                break;
            }
            $ids = array_map(fn (int|string $id): Id\NodeId => $this->storageIds->id((string) $id), array_keys($chunk));
            $in = Traversal\Direction::In === $test->direction;
            $criteria = $in ? new Filter\Criteria\EdgeCriteria(to: $ids, conditions: $test->conditions) : new Filter\Criteria\EdgeCriteria(from: $ids, conditions: $test->conditions);
            $with = [];
            foreach ($edges($criteria) as $edge => $props) {
                $with[$this->storageIds->qualified(($in ? $edge->to : $edge->from)->id())] = true;
            }
            $chunk = array_filter($chunk, static fn (string|int $id): bool => isset($with[(string) $id]) === $test->exists, \ARRAY_FILTER_USE_KEY);
        }

        return $chunk;
    }
}
