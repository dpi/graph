<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Id;

/**
 * Keeps one PathId object for each id string.
 *
 * @internal
 */
final class PathIdRepository
{
    /**
     * @var array<string, \WeakReference<PathId>>
     */
    private static array $ids = [];

    /**
     * @var (\Closure(string): PathId)|null
     */
    private static ?\Closure $make = null;

    /**
     * Returns the PathId for a string: the existing object while code still
     * has a reference, otherwise a new object.
     */
    public static function get(string $id): PathId
    {
        $pathId = (self::$ids[$id] ?? null)?->get();
        if (null === $pathId) {
            self::$make ??= \Closure::bind(static fn (string $id): PathId => new PathId($id), null, PathId::class);
            $pathId = (self::$make)($id);
            self::$ids[$id] = \WeakReference::create($pathId);
        }

        return $pathId;
    }

    public static function count(): int
    {
        return count(self::$ids);
    }

    /**
     * @internal PathId::__destruct() calls forget() when no code has a reference to the id
     */
    public static function forget(PathId $pathId): void
    {
        $held = (self::$ids[$pathId->value] ?? null)?->get();
        if (null === $held || $held === $pathId) {
            unset(self::$ids[$pathId->value]);
        }
    }
}
