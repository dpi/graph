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
 * Converts stored node or edge props into the props class the app wants.
 *
 * An adapter converts the props of every returned node and edge with the
 * factory (see PropsFactoryAwareInterface). So an app can get custom props
 * classes instead of NodeProps and EdgeProps.
 */
interface PropsFactoryInterface
{
    /**
     * Converts node props into the class the app wants.
     *
     * The store calls createNodeProps() after the node factory builds the node,
     * so the props class can depend on the node class.
     *
     * @param NodePropsInterface $props
     *   the stored node props, a NodeProps
     */
    public function createNodeProps(Node\NodeInterface $node, NodePropsInterface $props): NodePropsInterface;

    /**
     * Converts edge props into the class the app wants.
     *
     * @param EdgePropsInterface $props
     *   the stored edge props, an EdgeProps
     */
    public function createEdgeProps(Edge\Edge $edge, EdgePropsInterface $props): EdgePropsInterface;
}
