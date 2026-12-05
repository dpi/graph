<?php

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Node;

/**
 * An adapter that builds node objects with a NodeFactoryInterface.
 *
 * When no factory is set, the adapter uses NodeFactory, which builds plain Nodes.
 */
interface NodeFactoryAwareInterface extends Adapter\GraphAdapterInterface
{
    public function setNodeFactory(Node\NodeFactoryInterface $nodeFactory): void;
}
