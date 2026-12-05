<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Double;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Profile;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * A fake adapter that stores nothing and records each call from
 * GraphStoreInterface.
 */
final class RecordingAdapter implements Adapter\GraphAdapterInterface, Adapter\Profile\LoadReporterInterface
{
    use Algorithm\AlgorithmProviderTrait;

    /**
     * @var list<array{0: string, 1: array<string,mixed>}>
     *   [method, named arguments]
     */
    public array $calls = [];

    /**
     * @return array<string,mixed>
     */
    public function last(): array
    {
        return (array_last($this->calls) ?? throw new \LogicException('Nothing was called'))[1];
    }

    public function ensureSchema(): void
    {
        $this->calls[] = [__FUNCTION__, []];
    }

    public function reset(): void
    {
        $this->calls[] = [__FUNCTION__, []];
    }

    public function withNamespace(?string $namespace): static
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('namespace'))];

        return $this;
    }

    public function acceptsNamespace(string $namespace): bool
    {
        return true;
    }

    public function idProperty(): string
    {
        return Adapter\Storage\StorageIds::DEFAULT_PROPERTY;
    }

    public function withIdProperty(?string $property): static
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('property'))];

        return $this;
    }

    public function namespaces(): array
    {
        $this->calls[] = [__FUNCTION__, []];

        return [];
    }

    public function counts(): Adapter\GraphCounts
    {
        return Adapter\GraphCounts::of(0, 0);
    }

    public function drop(): void
    {
        $this->calls[] = [__FUNCTION__, []];
    }

    public function upsertNode(Id\NodeId $id, Props\NodePropsInterface $props): void
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id', 'props'))];
    }

    public function loadNode(Id\NodeId $id): ?Node\NodeWithProps
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id'))];

        return null;
    }

    public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable
    {
        $this->calls[] = [__FUNCTION__, null === $criteria ? [] : compact('criteria')];

        yield from [];
    }

    public function deleteNode(Id\NodeId $id): bool
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id'))];

        return false;
    }

    public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface $props): void
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('from', 'to', 'props'))];
    }

    public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable
    {
        $this->calls[] = [__FUNCTION__, null === $criteria ? [] : compact('criteria')];

        yield from [];
    }

    public function disconnect(Id\NodeId $from, Id\NodeId $to): bool
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('from', 'to'))];

        return false;
    }

    public function savePath(Id\PathId $id, array $nodeIds, Props\Props $props): void
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id', 'nodeIds', 'props'))];
    }

    public function loadPath(Id\PathId $id): ?Traversal\SavedPath
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id'))];

        return null;
    }

    public function paths(): iterable
    {
        $this->calls[] = [__FUNCTION__, []];

        yield from [];
    }

    public function deletePath(Id\PathId $id): bool
    {
        $this->calls[] = [__FUNCTION__, self::plain(compact('id'))];

        return false;
    }

    public function import(iterable $nodes, iterable $edges): void
    {
        $recorded = ['nodes' => [], 'edges' => []];
        foreach ($nodes as $id => $props) {
            $recorded['nodes'][(string) $id] = $props->toArray();
        }
        foreach ($edges as $edge => $props) {
            $recorded['edges'][] = [(string) $edge->from->id(), (string) $edge->to->id(), $props->toArray()];
        }
        $this->calls[] = [__FUNCTION__, $recorded];
    }

    /**
     * Each service records the query, as [algorithm interface, ['query' =>
     * query]].
     */
    protected function algorithms(): Algorithm\Algorithms
    {
        $record = function (string $algorithm, object $query): void {
            $this->calls[] = [$algorithm, ['query' => $query]];
        };

        return new Algorithm\Algorithms([
            Algorithm\FewestHops\FewestHops::class => new class($record) implements Algorithm\FewestHops\FewestHops {
                /**
                 * @param \Closure(string, object): void $record
                 */
                public function __construct(
                    private \Closure $record,
                ) {
                }

                public function find(Algorithm\FewestHops\FewestHopsQuery $query): ?Traversal\Path
                {
                    ($this->record)(Algorithm\FewestHops\FewestHops::class, $query);

                    return null;
                }
            },
            Algorithm\CheapestPaths\CheapestPaths::class => new class($record) implements Algorithm\CheapestPaths\CheapestPaths {
                /**
                 * @param \Closure(string, object): void $record
                 */
                public function __construct(
                    private \Closure $record,
                ) {
                }

                public function find(Algorithm\CheapestPaths\CheapestPathsQuery $query): array
                {
                    ($this->record)(Algorithm\CheapestPaths\CheapestPaths::class, $query);

                    return [];
                }
            },
            Algorithm\Reachable\Reachable::class => new class($record) implements Algorithm\Reachable\Reachable {
                /**
                 * @param \Closure(string, object): void $record
                 */
                public function __construct(
                    private \Closure $record,
                ) {
                }

                public function find(Algorithm\Reachable\ReachableQuery $query): Traversal\ReachableResult
                {
                    ($this->record)(Algorithm\Reachable\Reachable::class, $query);

                    return Traversal\ReachableResult::of([]);
                }
            },
            Algorithm\Neighbours\Neighbours::class => new Algorithm\Neighbours\EdgeCriteriaNeighbours($this),
        ]);
    }

    public function lastLoad(): Profile\GraphLoad
    {
        return new Profile\GraphLoad(1.5, 3, 2);
    }

    /**
     * The arguments in storage form: each NodeId as a string.
     *
     * @param array<mixed> $args
     *
     * @return array<mixed>
     */
    private static function plain(array $args): array
    {
        return array_map(static fn (mixed $arg): mixed => match (true) {
            $arg instanceof Id\NodeId, $arg instanceof Id\PathId => $arg->value,
            $arg instanceof Props\PropsInterface => $arg->toArray(),
            is_array($arg) => self::plain($arg),
            default => $arg,
        }, $args);
    }
}
