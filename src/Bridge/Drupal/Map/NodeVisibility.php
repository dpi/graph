<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Map;

use Dpi\Graph\Node;

/**
 * Checks which nodes the current user can view.
 *
 * A search uses this to skip what the user cannot view (NeighborhoodSearch).
 */
interface NodeVisibility
{
    /**
     * Prepares to check nodes read together, such as by loading the entities of
     * the nodes in one go per type.
     */
    public function preloadNodes(Node\Nodes $nodes): void;

    /**
     * Checks whether the user can view a node.
     */
    public function viewable(Node\NodeInterface $node): bool;
}
