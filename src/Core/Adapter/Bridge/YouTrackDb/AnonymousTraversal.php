<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

/**
 * Gremlin's `__`: the start of an anonymous traversal, which is a traversal passed to a step, as in `by(__.out())`.
 * Import AnonymousTraversal as `__`. Then `__::out('EDGE')` is a GremlinTraversal whose first step is out('EDGE').
 *
 * @mixin GremlinTraversal
 */
final class AnonymousTraversal
{
    /**
     * @param list<mixed> $args
     */
    public static function __callStatic(string $step, array $args): GremlinTraversal
    {
        return new GremlinTraversal()->__call($step, $args);
    }
}
