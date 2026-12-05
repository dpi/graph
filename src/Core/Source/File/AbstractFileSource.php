<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\File;

use Dpi\Graph\Adapter;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Path;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Support;

/**
 * A source that reads a graph from a directory of files, the same graph as a
 * FileAdapter on the directory.
 *
 * The files are read on first use. A cost query skips edges without distanceKm,
 * minutes, toll or open, and those edges always pass the filters.
 *
 * @phpstan-import-type FileRows from Adapter\File\FileFormat
 */
abstract class AbstractFileSource implements Source\GraphSourceInterface
{
    private readonly Adapter\File\FileAdapter $adapter;

    /**
     * @var FileRows|null
     *   nodes, edges and paths
     */
    private ?array $rows = null;

    /**
     * @param string|Adapter\File\FileAdapter $directory
     *   the directory to read, in static::format(); or an adapter, read in the
     *   adapter format
     */
    final public function __construct(
        string|Adapter\File\FileAdapter $directory,
        private readonly int $seed = 1,
    ) {
        $this->adapter = $directory instanceof Adapter\File\FileAdapter ? $directory : new Adapter\File\FileAdapter($directory, static::format());
    }

    /**
     * The file format, when the source gets a directory path.
     */
    abstract protected static function format(): Adapter\File\FileFormat;

    /**
     * Whether $adapter uses the same file format as this source.
     *
     * If true, loading the source into the adapter only copies the files.
     */
    final public function sameFormatAs(Adapter\File\FileAdapter $adapter): bool
    {
        return $this->adapter->format::class === $adapter->format::class;
    }

    final public function nodeCount(): int
    {
        return count($this->rows()[0]);
    }

    final public function edgeCount(): int
    {
        return count($this->rows()[1]);
    }

    final public function nodes(): iterable
    {
        foreach ($this->rows()[0] as $row) {
            yield new Node\Node(Id\NodeId::fromData($row['id'])) => Props\NodeProps::of(array_diff_key($row, ['id' => true]));
        }
    }

    final public function edges(): iterable
    {
        foreach ($this->rows()[1] as $row) {
            yield Edge\Edge::of(new Node\Node(Id\NodeId::fromData($row['from'])), new Node\Node(Id\NodeId::fromData($row['to']))) => Props\EdgeProps::of(array_diff_key($row, ['from' => true, 'to' => true]));
        }
    }

    final public function paths(): iterable
    {
        foreach ($this->rows()[2] as $row) {
            $nodes = is_array($row['nodes'] ?? null) ? array_map(Id\NodeId::fromData(...), array_values($row['nodes'])) : [];
            yield new Path\PathWithProps(Id\PathId::of(Support\Value::string($row['id'])), $nodes, Props\Props::of(array_diff_key($row, ['id' => true, 'nodes' => true])));
        }
    }

    final public function pairs(int $count, int $hops): array
    {
        $out = [];
        foreach ($this->edges() as $edge => $props) {
            $out[$edge->from->id()->value][] = $edge->to->id()->value;
        }

        return Source\Bench\RandomWalk::pairs($out, $this->seed, $count, $hops);
    }

    /**
     * @return FileRows
     */
    private function rows(): array
    {
        return $this->rows ??= $this->adapter->rows();
    }
}
