<?php

declare(strict_types=1);

namespace Dpi\Graph\Traversal;

/**
 * The direction a search follows edges.
 */
enum Direction
{
    case Out;
    case In;
}
