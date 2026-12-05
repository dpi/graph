<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

/**
 * The result of GraphSourceLoader::load(): the number of nodes, edges and
 * paths, and the written files when the store uses files.
 */
final readonly class Loaded
{
    /**
     * @param int<0, max> $nodes
     * @param int<0, max> $edges
     * @param int<0, max> $paths
     * @param list<string> $files
     *   the written files; empty when the store does not use files
     */
    public function __construct(
        public int $nodes,
        public int $edges,
        public int $paths,
        public array $files = [],
    ) {
    }
}
