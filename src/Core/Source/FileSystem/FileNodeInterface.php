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
 * A file as a graph node: the actual file in a file system, not a record about
 * the file (such as a database row).
 *
 * The node id is a hash (see FileIds), so the node stores the file location in
 * `scheme`, `path` and `uri`.
 *
 * Only a file system sets `present` on a node. A node created only from a link
 * has no `present` property, so a link never overrides a file system that found
 * the file.
 */
interface FileNodeInterface extends Node\NodeInterface
{
    /**
     * The property that shows the file system found the file.
     *
     * The property is true or missing.
     */
    public const PRESENT = 'present';

    public function uri(): FileUri;

    /**
     * The node properties: at least `fileSystem`, `scheme`, `path`, `uri` and
     * `directory`.
     *
     * With $file, the properties also include `present` and the other file
     * system data.
     *
     * @param FileInfo|null $file
     *   null when no file system checked for the file, and the file is only
     *   known from a link
     */
    public function props(?FileInfo $file = null): FileNodeProps;
}
