<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Usage;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * One node at the other end of a use, with the trail and the references.
 *
 * The node uses the start node (UsageResolver::usedBy()), or the start node
 * uses the node (UsageResolver::uses()). The trail is the carriers between
 * the two ends. The references make the use.
 */
final readonly class Usage
{
    /**
     * @param Node\NodeWithProps $end
     *   the end graph node and node props
     * @param int $hops
     *   the number of references between the end node and the start node
     * @param Node\Nodes $trail
     *   the carriers between the two ends and the carrier props, in the order
     *   the references run: from the user towards what is used. Empty for a
     *   direct reference.
     * @param Edge\Edges $edges
     *   the references as graph edges, in the same order, one more than the
     *   trail. The `relation` says what each reference is, and the `field` says
     *   which fields the references are in.
     * @param list<Bridge\Profile\Timing> $timings
     *   the lookups of the edges, one each, when profiling. A lookup is shared
     *   when another row looked up the edge.
     */
    public function __construct(
        public Node\NodeWithProps $end,
        public int $hops,
        public Node\Nodes $trail,
        public Edge\Edges $edges = new Edge\Edges(),
        public array $timings = [],
    ) {
    }

    /**
     * Gets the end, then the trail, each with the node props.
     *
     * @return \Generator<Node\NodeInterface, Props\NodePropsInterface>
     */
    public function nodes(): \Generator
    {
        yield $this->end->node => $this->end->props;
        yield from $this->trail;
    }
}
