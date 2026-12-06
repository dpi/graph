<?php

/*
 * This file is part of dpi/graph-youtrackdb-adapter.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Bridge\YouTrackDb;

/**
 * A value of a TinkerPop enum (T, Direction, Merge, Scope). GraphBinary writes the enum's type code and the value's
 * name.
 */
final readonly class Token
{
    /**
     * @param string $type the type code, a byte
     */
    private function __construct(
        public string $type,
        public string $name,
    ) {
    }

    /**
     * T.label, as a key in a mergeV() or mergeE() lookup map.
     */
    public static function label(): self
    {
        return new self("\x20", 'label');
    }

    /**
     * T.id, as an argument to by().
     */
    public static function id(): self
    {
        return new self("\x20", 'id');
    }

    /**
     * Direction.from (OUT): the start node in a mergeE() lookup.
     */
    public static function from(): self
    {
        return new self("\x18", 'OUT');
    }

    /**
     * Direction.to (IN): the end node in a mergeE() lookup.
     */
    public static function to(): self
    {
        return new self("\x18", 'IN');
    }

    public static function onCreate(): self
    {
        return new self("\x2E", 'onCreate');
    }

    public static function onMatch(): self
    {
        return new self("\x2E", 'onMatch');
    }

    public static function local(): self
    {
        return new self("\x1F", 'local');
    }
}
