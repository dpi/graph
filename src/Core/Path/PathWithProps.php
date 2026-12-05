<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Path;

use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A saved path as stored: the path id, the visited node ids in order, and the
 * path properties without `id`.
 *
 * @phpstan-import-type PropsArray from Props\PropsInterface
 */
final readonly class PathWithProps
{
    public Props\Props $props;

    /**
     * @param list<Id\NodeId> $nodes
     *   in order; a node visited twice appears twice
     * @param Props\Props|array<string, mixed> $props
     *   an array becomes Props
     */
    public function __construct(
        public Id\PathId $id,
        public array $nodes,
        Props\Props|array $props = [],
    ) {
        $this->props = Props\Props::of($props);
    }

    /**
     * The path node ids and the path properties.
     *
     * @return array{nodes: list<string>, props: PropsArray}
     */
    public function toArray(): array
    {
        return ['nodes' => Id\NodeId::values(...$this->nodes), 'props' => $this->props->toArray()];
    }
}
