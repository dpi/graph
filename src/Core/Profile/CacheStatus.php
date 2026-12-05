<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Profile;

/**
 * Whether a path query read the graph from the adapter cache
 * (GraphLoad::$cache).
 */
enum CacheStatus: string
{
    /**
     * The graph came from the cache.
     */
    case Hit = 'hit';

    /**
     * The graph was not in the cache, so the graph was read from storage.
     */
    case Miss = 'miss';

    /**
     * The adapter has no cache, or the cache is disabled.
     */
    case Disabled = 'disabled';
}
