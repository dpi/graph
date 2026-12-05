<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\File;

/**
 * How FileAdapter lays out the graph in files.
 *
 * @internal
 *
 * @phpstan-type FileRows array{list<array<string,mixed>>, list<array<string,mixed>>, list<array<string,mixed>>}
 *
 * @template TName of string = string
 *   the file names, so encode() and decode() only get names from names()
 */
interface FileFormat
{
    /**
     * @return list<TName>
     *   the file names the format reads and writes
     */
    public function names(): array;

    /**
     * @param FileRows $rows
     *   nodes, edges and paths
     * @param array<TName, resource> $files
     *   file name => writable stream, for every name in names()
     */
    public function encode(array $rows, array $files): void;

    /**
     * @param array<TName, resource> $files
     *   file name => readable stream, for existing files
     *
     * @return FileRows
     *   nodes, edges and paths
     */
    public function decode(array $files): array;
}
