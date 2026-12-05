<?php

declare(strict_types=1);

namespace Dpi\Graph\Source;

use Dpi\Graph\Id;

/**
 * The start and end of a route search, from GraphSourceInterface::pairs().
 *
 * Unlike an Edge, Endpoints do not need an edge between the two nodes.
 */
final readonly class Endpoints
{
    public function __construct(
        public Id\NodeId $from,
        public Id\NodeId $to,
    ) {
    }
}
