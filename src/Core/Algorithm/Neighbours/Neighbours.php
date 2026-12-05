<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Neighbours;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Edge;

/**
 * Finds the edges one hop from one or more nodes: the edges from the nodes
 * (Direction::Out), or to the nodes (Direction::In), in no particular order. A
 * missing node has no edges.
 */
interface Neighbours extends Algorithm\Algorithm
{
    public function find(NeighboursQuery $query): Edge\Edges;
}
