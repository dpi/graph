<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Usage;

/**
 * How far a usage search follows references.
 *
 * UsageResolver::uses() follows references from the start node.
 * UsageResolver::usedBy() follows references back to the start node.
 */
enum Reach: string
{
    /**
     * Follows every reference, up to the stops. The search lists the
     * whole network of the start node.
     */
    case Full = 'full';

    /**
     * Follows the carriers, then one reference more, so the search
     * lists what the start node itself references.
     */
    case Direct = 'direct';
}
