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
 * Keeps one NodeId object for each value and property.
 *
 * The repository keeps a weak reference to each NodeId. A NodeId stays in the
 * repository while any code has a reference to the NodeId. When no code has a
 * reference, the repository removes the NodeId, and the next request for the
 * same id creates a new object.
 *
 * There is one repository per process, because each id is a single object only
 * when all ids come from the same repository.
 *
 * @internal
 */
final class NodeIdRepository
{
    /**
     * @var array<string, \WeakReference<NodeId>>
     *   by key()
     */
    private static array $ids = [];

    /**
     * @var (\Closure(string, ?string): NodeId)|null
     */
    private static ?\Closure $make = null;

    public static function get(string $value, ?string $property = null): NodeId
    {
        $key = self::key($value, $property);
        $nodeId = (self::$ids[$key] ?? null)?->get();
        if (null === $nodeId) {
            self::$make ??= \Closure::bind(
                closure: static fn (string $value, ?string $property): NodeId => new NodeId($value, $property),
                newThis: null,
                newScope: NodeId::class,
            );
            $nodeId = (self::$make)($value, $property);
            self::$ids[$key] = \WeakReference::create($nodeId);
        }

        return $nodeId;
    }

    public static function count(): int
    {
        return count(self::$ids);
    }

    /**
     * @internal NodeId::__destruct() calls forget() when no code has a reference to the id
     */
    public static function forget(NodeId $nodeId): void
    {
        $key = self::key($nodeId->value, $nodeId->property);
        // During NodeId destruction, the weak reference still points to the
        // NodeId.
        $held = (self::$ids[$key] ?? null)?->get();
        if (null === $held || $held === $nodeId) {
            unset(self::$ids[$key]);
        }
    }

    /**
     * Builds the lookup key: the property, `:`, then the value. A property name
     * never contains `:`. An id without a property uses an empty property name.
     */
    private static function key(string $value, ?string $property): string
    {
        return ($property ?? '') . ':' . $value;
    }
}
