<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

use Dpi\Graph\Edge;
use Dpi\Graph\Node;

/**
 * The default PropsFactoryInterface.
 *
 * Returns the stored props unchanged: NodeProps and EdgeProps.
 */
final class PropsFactory implements PropsFactoryInterface
{
    public function createNodeProps(Node\NodeInterface $node, NodePropsInterface $props): NodePropsInterface
    {
        return $props;
    }

    public function createEdgeProps(Edge\Edge $edge, EdgePropsInterface $props): EdgePropsInterface
    {
        return $props;
    }
}
