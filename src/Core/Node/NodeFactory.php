<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * The default NodeFactoryInterface. Always builds a \Dpi\Graph\Node\Node implementation of NodeInterface.
 */
final class NodeFactory implements NodeFactoryInterface
{
    public function create(Id\NodeId $id, Props\NodePropsInterface $props): NodeWithProps
    {
        return new NodeWithProps(Node::fromStored($id, $props), $props);
    }
}
