<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Props;

/**
 * Thrown by an adapter when its engine cannot store or query a property name.
 *
 * Core accepts any non-empty property name. Each adapter rejects the names its
 * engine cannot handle safely, when they are written and when they are queried.
 */
final class UnsupportedPropertyNameException extends \InvalidArgumentException
{
    /**
     * @param class-string $adapter
     * @param string $reason
     *   why the engine cannot use the name, as a sentence fragment
     */
    public function __construct(
        public readonly string $name,
        public readonly string $adapter,
        string $reason,
    ) {
        parent::__construct(sprintf("%s cannot use the property name '%s': %s", $adapter, $name, $reason));
    }
}
