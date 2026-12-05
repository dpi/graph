<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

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
