<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

use Dpi\Graph\Props;
use Dpi\Graph\Sync;

/**
 * Merges the properties of an edge that several origins lead to.
 *
 * For example, an alias and a redirect from one URL to another URL. The
 * properties are merged as EdgeSet merges the references of one origin
 * (ReferenceEdgeProps::merge()).
 *
 * For the node properties, the later value wins.
 *
 * @internal
 */
final class EdgeMerge implements Sync\PropsMergeInterface
{
    public function node(Props\NodePropsInterface $props, Props\NodePropsInterface $more): Props\NodePropsInterface
    {
        return $props->with($more);
    }

    public function edge(Props\EdgePropsInterface $props, Props\EdgePropsInterface $more): Props\EdgePropsInterface
    {
        return ReferenceEdgeProps::of($props)->merge($more);
    }
}
