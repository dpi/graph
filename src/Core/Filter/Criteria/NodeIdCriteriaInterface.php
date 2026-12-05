<?php

declare(strict_types=1);

namespace Dpi\Graph\Filter\Criteria;

use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * @template-covariant T of Node\NodeInterface = Node\NodeInterface
 *
 * @extends NodeCriteriaInterface<T>
 */
interface NodeIdCriteriaInterface extends NodeCriteriaInterface
{
    /**
     * @var list<Id\NodeId>|null
     *   null for any id
     */
    public ?array $ids { get; }
}
