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
 * Generic properties: saved path props, or other data that is not node or edge
 * data (see NodeProps and EdgeProps).
 *
 * Props reserves no keys.
 */
final readonly class Props implements PropsInterface
{
    use PropsTrait;

    private const KEY = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * @throws \InvalidArgumentException
     *   when the key is not a valid property name
     */
    public static function assertKey(string $key): void
    {
        // @todo remove.
        if (1 !== preg_match(self::KEY, $key)) {
            throw new \InvalidArgumentException("Invalid property name '{$key}'");
        }
    }
}
