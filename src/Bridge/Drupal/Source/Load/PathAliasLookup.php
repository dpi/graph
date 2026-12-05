<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Load;

use Dpi\Graph\Id;

/**
 * The canonical path of a loaded entity (`/node/12`).
 *
 * The aliases of the path are looked up once for the whole chunk.
 *
 * @internal
 */
final readonly class PathAliasLookup
{
    /**
     * @param Id\NodeId $origin
     *   the entity node id
     */
    public function __construct(
        public string $path,
        public Id\NodeId $origin,
    ) {
    }
}
