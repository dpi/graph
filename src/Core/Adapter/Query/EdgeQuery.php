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
use Dpi\Graph\Props;

/**
 * Edge criteria in a form that any adapter can read, for any criteria class.
 *
 * - Converts ids and end nodes to qualified ids (see StorageIds)
 * - Collects the property tests (PropTests).
 * - Reads only the feature interfaces that the criteria class implements.
 * - An adapter reads edges with the narrowest option the adapter supports
 *   (ids, then start nodes, then end nodes), and select() runs the remaining
 *   tests and the paging.
 *
 * @phpstan-type EdgeRow array{0: string, 1: string, 2: array<string,mixed>}
 */
final readonly class EdgeQuery
{
    /**
     * @var array<string, true>|null
     *   "from\0to" => true
     */
    private ?array $pairSet;

    /**
     * @var array<string, true>|null
     */
    private ?array $fromSet;

    /**
     * @var array<string, true>|null
     */
    private ?array $toSet;

    /**
     * @param list<array{0: string, 1: string}>|null $ids
     *   [from, to]
     * @param list<string>|null $from
     * @param list<string>|null $to
     * @param positive-int|null $limit
     * @param int<0, max>|null $offset
     *   null for no order
     */
    private function __construct(
        public ?array $ids,
        public ?array $from,
        public ?array $to,
        public PropTests $tests,
        public ?int $limit,
        public ?int $offset,
        private Adapter\Storage\StorageIds $storageIds,
        private Props\PropsFactoryInterface $propsFactory,
    ) {
        $this->pairSet = null === $ids ? null : array_fill_keys(array_map(static fn (array $id): string => "{$id[0]}\0{$id[1]}", $ids), true);
        $this->fromSet = null === $from ? null : array_fill_keys($from, true);
        $this->toSet = null === $to ? null : array_fill_keys($to, true);
    }

    /**
     * @param Adapter\Storage\StorageIds $storageIds
     *   the adapter StorageIds
     * @param Props\PropsFactoryInterface $propsFactory
     *   the adapter props factory, which sets the props class of the edges from select()
     *
     * @throws \InvalidArgumentException
     *   on an invalid property name, a limit under 1, or an offset under 0
     */
    public static function of(?Filter\Criteria\EdgeCriteriaInterface $criteria, Adapter\Storage\StorageIds $storageIds, Props\PropsFactoryInterface $propsFactory): self
    {
        [$limit, $offset] = PropTests::page($criteria);
        $ids = $criteria instanceof Filter\Criteria\EdgeIdCriteriaInterface ? $criteria->ids : null;
        $ends = static fn (?array $nodes): ?array => null === $nodes ? null : $storageIds->qualifiedList(...$nodes)
            |> array_unique(...)
            |> array_values(...);

        return new self(
            ids: null === $ids ? null : array_unique($ids, \SORT_REGULAR)
                |> array_values(...)
                |> (static fn (array $edges): array => array_map(static fn (Edge\Edge $id): array => [$storageIds->qualified($id->from->id()), $storageIds->qualified($id->to->id())], $edges)),
            from: $criteria instanceof Filter\Criteria\EdgeEndsCriteriaInterface ? $ends($criteria->from) : null,
            to: $criteria instanceof Filter\Criteria\EdgeEndsCriteriaInterface ? $ends($criteria->to) : null,
            tests: PropTests::of($criteria),
            limit: $limit,
            offset: $offset,
            storageIds: $storageIds,
            propsFactory: $propsFactory,
        );
    }

    /**
     * Whether no edge can match, because the ids, start nodes or end nodes are an empty list.
     */
    public function none(): bool
    {
        return [] === $this->ids || [] === $this->from || [] === $this->to;
    }

    /**
     * Whether the edges must be sorted by start node, then end node.
     */
    public function ordered(): bool
    {
        return null !== $this->offset;
    }

    /**
     * Whether the storage should apply the offset and limit. True when there is an offset or limit, and the storage
     * runs all other tests. Pass $ends as true when the adapter filters ids, start nodes and end nodes in storage.
     */
    public function pagedInStorage(bool $ends = false): bool
    {
        return !$this->tests->any() && ($ends || (null === $this->ids && null === $this->from && null === $this->to)) && (null !== $this->limit || $this->offset > 0);
    }

    /**
     * Whether select() must filter the rows: an id, start node, end node or property test, or an offset or limit (unless
     * $paged says the storage already applied the offset and limit). When false, an adapter can return the rows
     * unchanged.
     */
    public function selects(bool $paged = false): bool
    {
        return $this->tests->any()
            || null !== $this->pairSet
            || null !== $this->fromSet
            || null !== $this->toSet
            || (!$paged && ($this->offset > 0 || null !== $this->limit));
    }

    /**
     * Whether an edge matches: the edge is one of the ids, starts at a start node, ends at an end node, and passes the
     * property tests. Each check runs only when the criteria include the check.
     *
     * @param array<string,mixed> $props
     */
    public function matches(string $from, string $to, array $props): bool
    {
        return (null === $this->pairSet || isset($this->pairSet["{$from}\0{$to}"]))
            && (null === $this->fromSet || isset($this->fromSet[$from]))
            && (null === $this->toSet || isset($this->toSet[$to]))
            && $this->tests->matches($props);
    }

    /**
     * Sorts $edges by start node, then end node (byte order), when ordered() is true. Otherwise returns $edges
     * unchanged. For adapters that cannot read edges in order.
     *
     * @param list<EdgeRow> $edges
     *
     * @return list<EdgeRow>
     */
    public function sort(array $edges): array
    {
        if ($this->ordered()) {
            usort($edges, static fn (array $a, array $b): int => 0 !== strcmp($a[0], $b[0]) ? strcmp($a[0], $b[0]) : strcmp($a[1], $b[1]));
        }

        return $edges;
    }

    /**
     * Yields the rows that match(), after the offset and up to the limit, as Edge and props objects. The props factory
     * sets the props class. When ordered() is true, $rows must be sorted. With $paged, the storage already applied the
     * offset and limit (pagedInStorage()).
     *
     * @param iterable<EdgeRow> $rows
     *   [from, to, properties]
     *
     * @return \Generator<Edge\Edge, Props\EdgePropsInterface>
     */
    public function select(iterable $rows, bool $paged = false): \Generator
    {
        $skip = $paged ? 0 : $this->offset ?? 0;
        $left = $paged ? null : $this->limit;
        if (!$this->selects($paged)) {
            // Nothing to filter: yield every row.
            foreach ($rows as [$from, $to, $props]) {
                $edge = $this->storageIds->edge($from, $to);
                yield $edge => $this->propsFactory->createEdgeProps($edge, Props\EdgeProps::of($props));
            }

            return;
        }
        foreach ($rows as [$from, $to, $props]) {
            if (!$this->matches($from, $to, $props)) {
                continue;
            }
            if ($skip > 0) {
                --$skip;
                continue;
            }

            $edge = $this->storageIds->edge($from, $to);
            yield $edge => $this->propsFactory->createEdgeProps($edge, Props\EdgeProps::of($props));

            if (null !== $left && 0 === --$left) {
                return;
            }
        }
    }
}
