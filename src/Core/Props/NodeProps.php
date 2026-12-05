<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

use Dpi\Graph\Adapter;

/**
 * Node properties.
 *
 * NodeProps is the default NodePropsInterface
 * Stores use this by default.
 */
final readonly class NodeProps implements NodePropsInterface
{
    use NodePropsTrait;

    /**
     * Keys that node props never contain.
     */
    public const RESERVED = [Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY];
}
