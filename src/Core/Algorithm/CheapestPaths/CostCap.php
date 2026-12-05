<?php

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\CheapestPaths;

use Dpi\Graph\Props;

/**
 * The maximum cost of a path: the sum of the edge property $prop along the path
 * is at most $max.
 */
final readonly class CostCap
{
    /**
     * @throws \InvalidArgumentException
     *   when $prop is not a valid property name
     */
    public function __construct(
        public string $prop,
        public int|float $max,
    ) {
        Props\Props::assertKey($prop);
    }
}
