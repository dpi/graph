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
 * Decides which paths a file system lists.
 *
 * A filter uses glob patterns in an include list, an exclude list, or both. A
 * pattern can match a file, a directory with everything inside (`cache`), or
 * files by name anywhere (`*.php`). When the filter does not include a file,
 * files() does not list the file, and file() does not find the file.
 *
 * Iterating a filter yields the patterns: each pattern is a key, and the value
 * is true for include, false for exclude.
 *
 * @extends \IteratorAggregate<string, bool>
 */
interface FileFilterInterface extends \IteratorAggregate
{
    /**
     * Whether the file system lists the file at $path.
     *
     * @param string $path
     *   relative to the file system root, normalised (FileUri::normalise())
     */
    public function includes(string $path): bool;

    /**
     * Whether a listing enters $directory, because the filter can include a
     * file inside the directory.
     *
     * @param string $directory
     *   relative to the file system root, normalised (FileUri::normalise())
     */
    public function enters(string $directory): bool;

    /**
     * @return \Traversable<string, bool>
     *   pattern => whether the pattern includes
     */
    public function getIterator(): \Traversable;
}
