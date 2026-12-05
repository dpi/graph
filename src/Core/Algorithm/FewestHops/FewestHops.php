<?php

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\FewestHops;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Traversal;

/**
 * Finds the path with the fewest hops. Only the query filter reads edge props.
 * A path from a node to the same node has zero hops, when the node exists and
 * passes the filter.
 */
interface FewestHops extends Algorithm\Algorithm
{
    /**
     * Returns null when no path exists within the query hops.
     *
     * @phpstan-impure the SQL adapter records the query cost for lastLoad()
     */
    public function find(FewestHopsQuery $query): ?Traversal\Path;
}
