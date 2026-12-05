<?php

declare(strict_types=1);

namespace Dpi\Graph\Node;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * Builds a node object from a stored id and properties.
 */
interface NodeFactoryInterface
{
    public function create(Id\NodeId $id, Props\NodePropsInterface $props): NodeWithProps;
}
