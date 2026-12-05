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
 * One write to a node, from Plan::between().
 */
final readonly class NodeChange
{
    /**
     * @param Props\NodePropsInterface $props
     *   the node properties after the write, including `origins`; empty for a
     *   delete
     * @param Props\NodePropsInterface|null $before
     *   the node properties in the graph before the write; null for a create
     * @param list<string> $removes
     *   the properties that an update removes. A merge cannot remove
     *   properties, so Plan::apply() rewrites the node with only $props.
     */
    public function __construct(
        public ChangeType $type,
        public Id\NodeId $id,
        public Props\NodePropsInterface $props,
        public ?Props\NodePropsInterface $before = null,
        public array $removes = [],
    ) {
    }
}
