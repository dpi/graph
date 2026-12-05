<?php

declare(strict_types=1);

namespace Dpi\Graph\Sync;

/**
 * The type of change to a node or edge.
 */
enum ChangeType
{
    case Create;
    case Update;
    case Delete;
}
