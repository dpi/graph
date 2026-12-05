<?php

declare(strict_types=1);

namespace Dpi\Graph\Algorithm\Search\Route;

/**
 * A found path as node ids in order, before the node data is loaded.
 */
final readonly class Route
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        public array $ids,
        public ?float $weight = null,
        public ?float $cost = null,
    ) {
    }
}
