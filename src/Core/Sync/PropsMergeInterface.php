<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Props;

/**
 * Combines the properties of a node or edge with several origins.
 *
 * The merge runs when Manifests combines manifests into one graph, and when a
 * Plan writes to a node or edge that already exists from another origin. The
 * merge never sees `origins`, because `origins` are handled separately.
 */
interface PropsMergeInterface
{
    /**
     * @param Props\NodePropsInterface $props
     *   the node properties so far
     * @param Props\NodePropsInterface $more
     *   the node properties from one more origin
     */
    public function node(Props\NodePropsInterface $props, Props\NodePropsInterface $more): Props\NodePropsInterface;

    /**
     * @param Props\EdgePropsInterface $props
     *   the edge properties so far
     * @param Props\EdgePropsInterface $more
     *   the edge properties from one more origin
     */
    public function edge(Props\EdgePropsInterface $props, Props\EdgePropsInterface $more): Props\EdgePropsInterface;
}
