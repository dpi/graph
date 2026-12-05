<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * The `origins` property of a node or edge: the ids of the source nodes it came
 * from.
 *
 * One source node can be the origin of many nodes, such as its own node and the
 * nodes for its URLs.
 *
 * A Plan deletes a node or edge when the last origin no longer includes the
 * node or edge. A node or edge without `origins` has no origin, so no Plan
 * deletes the node or edge.
 */
final class Origins
{
    public const PROP = 'origins';

    /**
     * @param Props\PropsInterface|array<string,mixed> $props
     *
     * @return list<Id\NodeId>|null
     *   the origins, sorted; null when the props have no origins
     */
    public static function of(Props\PropsInterface|array $props): ?array
    {
        $value = $props instanceof Props\PropsInterface ? $props->get(self::PROP) : $props[self::PROP] ?? null;
        if (!is_array($value)) {
            return null;
        }

        return array_filter($value, is_scalar(...))
            |> (static fn (array $origins): array => array_map(strval(...), $origins))
            |> self::sorted(...)
            |> Id\NodeId::list(...);
    }

    /**
     * @param Props\PropsInterface|array<string,mixed> $props
     */
    public static function has(Props\PropsInterface|array $props, Id\NodeId $origin): bool
    {
        return in_array($origin, self::of($props) ?? [], true);
    }

    /**
     * The origins as stored in `origins`: each id once, in byte order. So the
     * same origins always give the same list.
     *
     * @param iterable<Id\NodeId|string> $origins
     *
     * @return list<string>
     */
    public static function sorted(iterable $origins): array
    {
        $unique = [];
        foreach ($origins as $origin) {
            $unique[$origin instanceof Id\NodeId ? $origin->value : $origin] = true;
        }
        $list = array_map(strval(...), array_keys($unique));
        sort($list, \SORT_STRING);

        return $list;
    }
}
