<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Dpi\Graph\Node;

/**
 * The file systems of the graph files, keyed by scheme.
 *
 * FileSystemSource scans these file systems. Code with a file uri finds the
 * file node with FileSystems.
 *
 * The file node id is a hash of the file uri (see FileIds). To find the node,
 * hash the uri again, in the file system for the uri scheme. The uri cannot be
 * read from the id.
 *
 * @implements \IteratorAggregate<string, FileSystemInterface>
 */
final readonly class FileSystems implements \IteratorAggregate, \Countable
{
    /**
     * @var array<string, FileSystemInterface>
     *   keyed by scheme
     */
    private array $fileSystems;

    /**
     * @throws \InvalidArgumentException
     *   when two file systems have the same scheme
     */
    public function __construct(FileSystemInterface ...$fileSystems)
    {
        $byScheme = [];
        foreach ($fileSystems as $fileSystem) {
            if (isset($byScheme[$fileSystem->scheme()])) {
                throw new \InvalidArgumentException(sprintf('Two file systems have the scheme "%s"', $fileSystem->scheme()));
            }
            $byScheme[$fileSystem->scheme()] = $fileSystem;
        }
        $this->fileSystems = $byScheme;
    }

    public function has(string $scheme): bool
    {
        return isset($this->fileSystems[$scheme]);
    }

    /**
     * @throws \OutOfBoundsException
     *   when no file system has the scheme
     */
    public function get(string $scheme): FileSystemInterface
    {
        return $this->fileSystems[$scheme] ?? throw new \OutOfBoundsException(sprintf('No file system has the scheme "%s"; there are [%s]', $scheme, implode(', ', array_keys($this->fileSystems))));
    }

    /**
     * The node for the file at $uri, even when the file does not exist.
     *
     * Null when no file system has the uri scheme, or when $uri is not a file
     * uri.
     */
    public function node(FileUri|string $uri): ?FileNodeInterface
    {
        $uri = self::uri($uri);

        return null === $uri || !$this->has($uri->scheme) ? null : $this->get($uri->scheme)->node($uri);
    }

    /**
     * The node for the file at $uri, with the same properties as from
     * FileSystemSource.
     *
     * Null when the file does not exist, or when no file system has the uri
     * scheme.
     *
     * @return Node\NodeWithProps<FileNodeInterface>|null
     */
    public function file(FileUri|string $uri): ?Node\NodeWithProps
    {
        $uri = self::uri($uri);
        if (null === $uri || !$this->has($uri->scheme)) {
            return null;
        }
        $fileSystem = $this->get($uri->scheme);
        $file = $fileSystem->file($uri);
        if (null === $file) {
            return null;
        }
        $node = $fileSystem->node($uri);

        return new Node\NodeWithProps($node, $node->props($file));
    }

    /**
     * @return \ArrayIterator<string, FileSystemInterface>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->fileSystems);
    }

    public function count(): int
    {
        return count($this->fileSystems);
    }

    private static function uri(FileUri|string $uri): ?FileUri
    {
        if ($uri instanceof FileUri) {
            return $uri;
        }
        try {
            return FileUri::parse($uri);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
