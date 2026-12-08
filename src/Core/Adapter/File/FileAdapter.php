<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\File;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Support;
use Dpi\Graph\Traversal;
use Dpi\Graph\Traversal\Path;
use Safe\Exceptions\FilesystemException;

use function Safe\fclose;
use function Safe\fopen;
use function Safe\mkdir;
use function Safe\realpath;
use function Safe\rename;
use function Safe\rmdir;
use function Safe\scandir;
use function Safe\unlink;

/**
 * A graph stored as JSON files in a directory (nodes.json, edges.json, paths.json).
 *
 * The adapter reads the files on first use and keeps the graph in memory. Writes change only the memory. Call save()
 * to write the files.
 *
 * @phpstan-import-type FileRows from FileFormat
 */
final class FileAdapter implements Adapter\GraphAdapterInterface, Adapter\Storage\NodeFactoryAwareInterface, Adapter\Storage\PropsFactoryAwareInterface, Algorithm\Search\Source\SearchSourceInterface
{
    use Adapter\Storage\IdPropertyTrait;
    use Adapter\Storage\NodeFactoryAwareTrait;
    use Adapter\Storage\PropsFactoryAwareTrait;
    use Algorithm\AlgorithmProviderTrait;

    /**
     * A namespace is a lower-case directory name that does not start with ".". Lower case is required because some file
     * systems are not case-sensitive, where <directory>/Ab and <directory>/ab are the same directory.
     */
    private const NAMESPACE_PATTERN = '/^[a-z0-9_-][a-z0-9_.-]{0,63}$/';
    private const NAMESPACE_RULE = 'up to 64 lower-case letters, digits, "_", "." or "-", not starting with "."';

    private bool $loaded = false;

    private readonly string $root;

    /**
     * @var array<string, array<string,mixed>>
     *   qualified id => props
     */
    private array $nodes = [];

    /**
     * @var array<string, array{from: string, to: string, props: array<string,mixed>}>
     *   "from\0to" => edge
     */
    private array $edges = [];

    /**
     * @var array<string, array{nodes: list<string>, props: array<string,mixed>}>
     *   id => path, with path nodes as qualified ids
     */
    private array $paths = [];

    /**
     * @var array<string, Algorithm\Search\Graph\CompactGraph>
     *   built graphs, keyed by search scope
     */
    private array $graphs = [];

    /**
     * The directory of the files: the root directory, or the namespace subdirectory.
     */
    private readonly string $directory;

    /**
     * @param string|null $namespace
     *   see withNamespace()
     */
    public function __construct(
        string $directory,
        public readonly FileFormat $format = new JsonFormat(),
        private readonly ?string $namespace = null,
    ) {
        $this->root = $directory;
        $this->directory = null === Adapter\Storage\GraphNamespace::check(
            namespace: $namespace,
            pattern: self::NAMESPACE_PATTERN,
            rule: self::NAMESPACE_RULE,
        )
            ? $directory
            : rtrim($directory, '/') . '/' . $namespace;
    }

    public function ensureSchema(): void
    {
    }

    public function reset(): void
    {
        $this->nodes = $this->edges = $this->paths = $this->graphs = [];
        // No need to read the files, because reset() discards the file contents.
        $this->loaded = true;
    }

    /**
     * A namespace is a subdirectory: <directory>/<namespace>.
     */
    #[\NoDiscard]
    public function withNamespace(?string $namespace): static
    {
        return new self(
            directory: $this->root,
            format: $this->format,
            namespace: $namespace,
        )
            |> $this->keepPropsFactory(...)
            |> $this->keepNodeFactory(...)
            |> $this->keepIdProperty(...);
    }

    /**
     * Returns a new adapter on the same directory. Like withNamespace(), the new adapter reads the files again, and reads
     * the ids with the new id property.
     */
    #[\NoDiscard]
    public function withIdProperty(?string $property): static
    {
        $adapter = new self(
            directory: $this->root,
            format: $this->format,
            namespace: $this->namespace,
        )
            |> $this->keepPropsFactory(...)
            |> $this->keepNodeFactory(...);

        return clone($adapter, ['storageIds' => new Adapter\Storage\StorageIds($property ?? Adapter\Storage\StorageIds::DEFAULT_PROPERTY)]);
    }

    public function acceptsNamespace(string $namespace): bool
    {
        return 1 === preg_match(self::NAMESPACE_PATTERN, $namespace);
    }

    /**
     * Lists the namespaces with a subdirectory that has at least one format file.
     */
    public function namespaces(): array
    {
        $root = rtrim($this->root, '/');
        $hasFormatFile = fn (string $name): bool => array_any(
            $this->format->names(),
            static fn (string $file): bool => is_file("{$root}/{$name}/{$file}"),
        );

        return (is_dir($root) ? scandir($root) : [])
            |> (static fn (array $names): array => array_filter($names, $hasFormatFile))
            |> (static fn (array $names): array => Adapter\Storage\GraphNamespace::extract($names, '/^(.+)$/', self::NAMESPACE_PATTERN));
    }

    /**
     * Counts the data in memory, including data not yet saved to the files.
     */
    public function counts(): Adapter\GraphCounts
    {
        return Adapter\GraphCounts::lazy(
            function (): int {
                $this->load();

                return count($this->nodes);
            },
            function (): int {
                $this->load();

                return count($this->edges);
            },
        );
    }

    /**
     * Deletes the format files. Also deletes the namespace subdirectory when the subdirectory is empty.
     */
    public function drop(): void
    {
        $this->reset();
        foreach ($this->format->names() as $name) {
            if (is_file($path = rtrim($this->directory, '/') . '/' . $name)) {
                unlink($path);
            }
        }
        if (null !== $this->namespace && is_dir($this->directory) && [] === array_diff(scandir($this->directory), ['.', '..'])) {
            rmdir($this->directory);
        }
    }

    public function upsertNode(Id\NodeId $nodeId, Props\NodePropsInterface $props): void
    {
        $id = $this->storageIds()->qualified($nodeId);
        $this->changed();
        $this->nodes[$id] = [...$this->nodes[$id] ?? [], ...$props->toArray()];
    }

    public function loadNode(Id\NodeId $nodeId): ?Node\NodeWithProps
    {
        $id = $this->storageIds()->qualified($nodeId);
        $this->load();

        return isset($this->nodes[$id]) ? $this->nodeOf($id, $this->nodes[$id]) : null;
    }

    public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable
    {
        $query = Adapter\Query\NodeQuery::of($criteria, $this->storageIds());
        $this->load();
        $ids = null === $query->ids ? $this->nodeIds() : array_filter($query->ids, fn (string $id): bool => isset($this->nodes[$id]))
            |> array_values(...);
        $rows = (function () use ($query, $ids): \Generator {
            foreach ($query->sort($ids) as $id) {
                yield $id => $this->nodes[$id];
            }
        })();

        foreach ($query->select($rows, edges: $this->edges(...)) as $id => $props) {
            $node = $this->nodeOf($id, $props, $query->class);

            yield $node->node => $node->props;
        }
    }

    public function deleteNode(Id\NodeId $nodeId): bool
    {
        $id = $this->storageIds()->qualified($nodeId);
        $this->load();
        foreach ($this->paths as $pathId => $path) {
            if (in_array($id, $path['nodes'], true)) {
                throw new \InvalidArgumentException("Node '{$nodeId}' is on saved path '{$pathId}'");
            }
        }
        if (!isset($this->nodes[$id])) {
            return false;
        }

        $this->changed();
        unset($this->nodes[$id]);
        // Scans all edges, because the edge key needs both nodes.
        foreach ($this->edges as $key => $edge) {
            if ($edge['from'] === $id || $edge['to'] === $id) {
                unset($this->edges[$key]);
            }
        }

        return true;
    }

    public function connect(Id\NodeId $fromId, Id\NodeId $toId, Props\EdgePropsInterface $props): void
    {
        [$from, $to] = $this->storageIds()->qualifiedList($fromId, $toId);
        $this->changed();
        $this->assertNodes([$from, $to]);
        $key = "{$from}\0{$to}";
        $this->edges[$key] = ['from' => $from, 'to' => $to, 'props' => [...$this->edges[$key]['props'] ?? [], ...$props->toArray()]];
    }

    public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable
    {
        $query = Adapter\Query\EdgeQuery::of($criteria, $this->storageIds(), $this->propsFactory());
        $this->load();
        $edges = [];
        if (null === $query->ids) {
            foreach ($this->edges as $edge) {
                $edges[] = [$edge['from'], $edge['to'], $edge['props']];
            }
        } else {
            foreach ($query->ids as [$from, $to]) {
                $edge = $this->edges["{$from}\0{$to}"] ?? null;
                if (null !== $edge) {
                    $edges[] = [$edge['from'], $edge['to'], $edge['props']];
                }
            }
        }

        yield from $query->select($query->sort($edges));
    }

    public function disconnect(Id\NodeId $fromId, Id\NodeId $toId): bool
    {
        [$from, $to] = $this->storageIds()->qualifiedList($fromId, $toId);
        $this->load();
        if (!isset($this->edges["{$from}\0{$to}"])) {
            return false;
        }

        $this->changed();
        unset($this->edges["{$from}\0{$to}"]);

        return true;
    }

    public function savePath(Id\PathId $pathId, array $nodeIds, Props\Props $props): void
    {
        [$id, $nodeIds] = [$pathId->value, $this->storageIds()->qualifiedList(...$nodeIds)];
        $this->load();
        $this->assertNodes($nodeIds);
        $this->paths[$id] = ['nodes' => $nodeIds, 'props' => [...$this->paths[$id]['props'] ?? [], ...$props->toArray()]];
    }

    public function loadPath(Id\PathId $pathId): ?Traversal\SavedPath
    {
        $id = $pathId->value;
        $this->load();
        if (!isset($this->paths[$id])) {
            return null;
        }
        $ids = $this->paths[$id]['nodes'];

        return new Traversal\SavedPath(
            $pathId,
            Props\Props::of($this->paths[$id]['props']),
            array_map(fn (string $nodeId): Node\NodeWithProps => $this->nodeOf($nodeId, $this->nodes[$nodeId]), $ids),
            $this->pathEdges($ids, array_map(static fn (array $edge): array => $edge['props'], $this->edges)),
        );
    }

    public function paths(): iterable
    {
        $this->load();
        foreach (array_map('strval', array_keys($this->paths)) as $id) {
            yield $this->storageIds()->path($id, $this->paths[$id]['nodes'], $this->paths[$id]['props']);
        }
    }

    public function deletePath(Id\PathId $pathId): bool
    {
        $id = $pathId->value;
        $this->load();
        if (!isset($this->paths[$id])) {
            return false;
        }
        unset($this->paths[$id]);

        return true;
    }

    public function import(iterable $nodes, iterable $edges): void
    {
        foreach ($nodes as $id => $props) {
            $this->upsertNode($id, $props);
        }
        foreach ($edges as $edge => $props) {
            $this->connect($edge->from->id(), $edge->to->id(), $props);
        }
    }

    /**
     * The graph is in memory, so every search reads the cached CompactGraph for the search scope.
     *
     * @param positive-int $maxHops
     */
    public function explore(string $from, int $maxHops, Algorithm\Search\SearchScope $scope): Algorithm\Search\Exploration\ExplorationInterface
    {
        return new Algorithm\Search\Exploration\WholeGraphExploration($maxHops, $this->graph($scope), $this->routeData(...));
    }

    protected function algorithms(): Algorithm\Algorithms
    {
        return new Algorithm\DefaultAlgorithms($this, $this, $this->storageIds())->all();
    }

    /**
     * Writes the format files into the directory, and replaces existing files.
     *
     * @return list<string>
     *   the files written
     */
    public function save(): array
    {
        $this->load();
        if (!is_dir($this->directory)) {
            try {
                mkdir($this->directory, 0o777, true);
            } catch (FilesystemException $e) {
                // The directory exists when another process created the directory first.
                if (!is_dir($this->directory)) {
                    throw $e;
                }
            }
        }

        // realpath() needs the directory to exist, to resolve `..` and links.
        $directory = realpath($this->directory);

        // Write to temporary files, then rename them all, so a failed encode never leaves partial files.
        $files = $temporary = [];
        try {
            foreach ($this->format->names() as $name) {
                $temporary[$name] = rtrim($directory, '/') . '/' . $name . '.' . bin2hex(random_bytes(4)) . '.tmp';
                $files[$name] = fopen($temporary[$name], 'wb');
            }
            $this->format->encode($this->rows(), $files);
        } catch (\Throwable $e) {
            array_walk($files, static fn ($handle) => fclose($handle));
            foreach ($temporary as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            throw $e;
        }

        $written = [];
        foreach ($files as $name => $handle) {
            fclose($handle);
            rename($temporary[$name], $written[] = rtrim($directory, '/') . '/' . $name);
        }

        return $written;
    }

    /**
     * All adapter data, as rows of the JSON files.
     *
     * @return FileRows
     *   nodes, edges and paths
     */
    public function rows(): array
    {
        $this->load();
        $data = static function (string $id): string|array {
            [$property, $value] = Adapter\Storage\StorageIds::split($id);

            return Adapter\Storage\StorageIds::DEFAULT_PROPERTY === $property ? $value : [$property => $value];
        };

        return [
            array_map(fn (string $id): array => ['id' => $data($id), ...$this->nodes[$id]], $this->nodeIds()),
            array_map(static fn (array $edge): array => ['from' => $data($edge['from']), 'to' => $data($edge['to']), ...$edge['props']], array_values($this->edges)),
            array_map(
                static fn (string $id, array $path): array => ['id' => $id, 'nodes' => array_map($data, $path['nodes']), ...$path['props']],
                array_map('strval', array_keys($this->paths)),
                array_values($this->paths),
            ),
        ];
    }

    private function graph(Algorithm\Search\SearchScope $scope): Algorithm\Search\Graph\CompactGraph
    {
        $this->load();

        return $this->graphs[serialize($scope)] ??= $this->build($scope);
    }

    private function build(Algorithm\Search\SearchScope $scope): Algorithm\Search\Graph\CompactGraph
    {
        $graph = new Algorithm\Search\Graph\CompactGraph();

        foreach ($this->nodeIds() as $id) {
            $node = $this->node($id);
            $matches = $scope->filter->nodeMatches($node);
            // The cached graph is shared by all start nodes. With an exempt start, any node can be the start, so add every node.
            if ($matches || $scope->filter->exemptStart) {
                $graph->addNode($id, startOnly: !$matches, terminal: $scope->terminals->matches($node));
            }
        }

        foreach ($this->edges as $edge) {
            [$from, $to] = Traversal\Direction::In === $scope->direction ? [$edge['to'], $edge['from']] : [$edge['from'], $edge['to']];
            // addEdgeOf() skips the edge when either node was filtered out.
            $graph->addEdgeOf($from, $to, $edge['props'], $scope->weightProp, $scope->costProp, $scope->filter);
        }

        return $graph;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;

        $files = [];
        try {
            foreach ($this->format->names() as $name) {
                if (is_file($path = rtrim($this->directory, '/') . '/' . $name)) {
                    $files[$name] = fopen($path, 'rb');
                }
            }
            [$nodes, $edges, $paths] = $this->format->decode($files);
        } finally {
            array_walk($files, static fn ($handle) => fclose($handle));
        }

        foreach ($nodes as $row) {
            $this->upsertNode($this->fileId($row['id'] ?? null), Props\NodeProps::of(array_diff_key($row, ['id' => true])));
        }
        foreach ($edges as $row) {
            $this->connect($this->fileId($row['from'] ?? null), $this->fileId($row['to'] ?? null), Props\EdgeProps::of(array_diff_key($row, ['from' => true, 'to' => true])));
        }
        foreach ($paths as $row) {
            $nodeIds = is_array($row['nodes'] ?? null) ? array_map($this->fileId(...), array_values($row['nodes'])) : [];
            $this->savePath(Id\PathId::of(Support\Value::string($row['id'] ?? null)), $nodeIds, Props\Props::of(array_diff_key($row, ['id' => true, 'nodes' => true])));
        }
    }

    /**
     * Converts a node id from the files into a NodeId. A plain value in the files is always stored in `id`, so when the
     * id property is different, the NodeId property is `id`.
     */
    private function fileId(mixed $data): Id\NodeId
    {
        $id = Id\NodeId::fromData($data);

        return null === $id->property && Adapter\Storage\StorageIds::DEFAULT_PROPERTY !== $this->idProperty()
            ? Id\NodeId::of($id->value, Adapter\Storage\StorageIds::DEFAULT_PROPERTY)
            : $id;
    }

    /**
     * Prepares for a node or edge write: loads the data and clears the cached graphs.
     */
    private function changed(): void
    {
        $this->load();
        $this->graphs = [];
    }

    /**
     * @param list<string> $ids
     * @param list<array{0: string, 1: string}> $edges
     */
    private function routeData(array $ids, array $edges): Algorithm\Search\Route\RouteData
    {
        $nodes = $found = [];
        foreach ($ids as $id) {
            $nodes[$id] = $this->nodeOf($id, $this->nodes[$id]);
        }
        foreach ($edges as [$from, $to]) {
            $found["{$from}\0{$to}"] = $this->edgeOf($from, $to, $this->edges["{$from}\0{$to}"]['props']);
        }

        return new Algorithm\Search\Route\RouteData($nodes, $found);
    }

    /**
     * @return array<string,mixed>
     *   the node properties, plus the id under the id property
     */
    private function node(string $id): array
    {
        return [...$this->nodes[$id], ...Adapter\Storage\StorageIds::idProps($id)];
    }

    /**
     * The qualified ids as strings. A qualified id is never numeric, but the cast makes sure the keys are strings.
     *
     * @return list<string>
     */
    private function nodeIds(): array
    {
        return array_map('strval', array_keys($this->nodes));
    }

    /**
     * @param list<string> $ids
     */
    private function assertNodes(array $ids): void
    {
        foreach ($ids as $id) {
            if (!isset($this->nodes[$id])) {
                throw new \InvalidArgumentException(sprintf("Unknown node '%s'", $this->storageIds()->id($id)));
            }
        }
    }
}
