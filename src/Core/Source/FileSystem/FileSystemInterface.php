<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

/**
 * A set of files, identified by a scheme.
 *
 * For example, `uploads://` and `storage://` are two file systems.
 * FileSystemSource scans each file system for files, and FileSystems finds the
 * file node from the file uri.
 *
 * Each implementation has a separate node class (FileNodeInterface).
 */
interface FileSystemInterface
{
    /**
     * The uri scheme of the files.
     */
    public function scheme(): string;

    /**
     * Streams all files, in no particular order.
     *
     * @return iterable<FileInfo>
     */
    public function files(): iterable;

    /**
     * The file at $uri, or null when the file does not exist.
     *
     * @throws \InvalidArgumentException
     *   when the uri has a different scheme
     */
    public function file(FileUri $uri): ?FileInfo;

    /**
     * The node for the file at $uri, even when the file does not exist.
     *
     * The same uri always gives the same node.
     *
     * @throws \InvalidArgumentException
     *   when the uri has a different scheme
     */
    public function node(FileUri $uri): FileNodeInterface;
}
