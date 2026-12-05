<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Edge;

use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * Keeps one Edge object for each pair of node ids, with a weak reference. Works
 * like NodeIdRepository.
 *
 * @internal
 */
final class EdgeRepository
{
    /**
     * @var array<string, \WeakReference<Edge>>
     *   keyed by the ids of both nodes (key())
     */
    private static array $ids = [];

    /**
     * @var (\Closure(Node\NodeInterface, Node\NodeInterface): Edge)|null
     */
    private static ?\Closure $make = null;

    public static function get(Node\NodeInterface $from, Node\NodeInterface $to): Edge
    {
        $key = self::key($from->id(), $to->id());
        $edgeId = (self::$ids[$key] ?? null)?->get();
        if (null === $edgeId) {
            self::$make ??= \Closure::bind(
                closure: static fn (Node\NodeInterface $from, Node\NodeInterface $to): Edge => new Edge($from, $to),
                newThis: null,
                newScope: Edge::class,
            );
            $edgeId = (self::$make)($from, $to);
            self::$ids[$key] = \WeakReference::create($edgeId);
        }

        return $edgeId;
    }

    /**
     * The number of edge ids in the repository.
     */
    public static function count(): int
    {
        return count(self::$ids);
    }

    /**
     * @internal Edge::__destruct()
     */
    public static function forget(Edge $edgeId): void
    {
        $key = self::key($edgeId->from->id(), $edgeId->to->id());
        $held = (self::$ids[$key] ?? null)?->get();
        if (null === $held || $held === $edgeId) {
            unset(self::$ids[$key]);
        }
    }

    /**
     * Builds the lookup key from the NodeId objects of both nodes.
     *
     * Each NodeId is a single shared object, and the edge nodes keep both
     * NodeId objects alive while the edge exists.
     */
    private static function key(Id\NodeId $from, Id\NodeId $to): string
    {
        return spl_object_id($from) . ':' . spl_object_id($to);
    }
}
