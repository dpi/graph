<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Sync;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * One write to an edge, from Plan::between().
 */
final readonly class EdgeChange
{
    public Id\NodeId $from;

    public Id\NodeId $to;

    /**
     * @param Props\EdgePropsInterface $props
     *   the edge properties after the write, including `origins`; empty for a
     *   delete
     * @param Props\EdgePropsInterface|null $before
     *   the edge properties in the graph before the write; null for a create
     * @param list<string> $removes
     *   the properties that an update removes. A merge cannot remove
     *   properties, so Plan::apply() rewrites the edge with only $props.
     */
    public function __construct(
        public ChangeType $type,
        public Edge\Edge $id,
        public Props\EdgePropsInterface $props,
        public ?Props\EdgePropsInterface $before = null,
        public array $removes = [],
    ) {
        $this->from = $id->from->id();
        $this->to = $id->to->id();
    }
}
