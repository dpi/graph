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
 * Merges like the store: a later property replaces an earlier property with the
 * same name.
 */
final class LastWins implements PropsMergeInterface
{
    public function node(Props\NodePropsInterface $props, Props\NodePropsInterface $more): Props\NodePropsInterface
    {
        return $props->with($more);
    }

    public function edge(Props\EdgePropsInterface $props, Props\EdgePropsInterface $more): Props\EdgePropsInterface
    {
        return $props->with($more);
    }
}
