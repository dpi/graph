<?php

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Node;

/**
 * Selects the nodes for GraphStoreInterface::nodes().
 *
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 */
interface NodeCriteriaInterface extends CriteriaInterface
{
    /**
     * The required class (or interface) of every returned node.
     *
     * @var class-string<T>|null
     *   Null allows any class
     */
    public ?string $class { get; }
}
