<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Profile;

use Dpi\Graph\Profile;

/**
 * An optional adapter interface for adapters that reports the cost of the last path query.
 */
interface LoadReporterInterface
{
    /**
     * How the last path query read the graph.
     *
     * Null when the last path query did not read the graph, or when no path
     * query has run yet.
     */
    public function lastLoad(): ?Profile\GraphLoad;
}
