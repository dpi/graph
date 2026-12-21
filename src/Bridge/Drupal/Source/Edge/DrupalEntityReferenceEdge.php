<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Edge;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;

/**
 * An edge from one node to another, as found in one language of a revision.
 *
 * The edge has a `relation` (Relation) that says what the edge means. When a
 * field of the `from` node contains the reference, the edge also has the field.
 *
 * EdgeSet merges these edges to one edge per pair of nodes.
 */
final class DrupalEntityReferenceEdge
{
    /**
     * @param string $relation
     *   what the edge means, such as Relation::REFERENCE
     * @param string|null $field
     *   the field, or the config entity property, of $from that contains the
     *   reference. Null for an edge that no field contains.
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL for a field that is not
     *   translatable
     * @param Bridge\Revision\RevisionStates $in
     *   the revision states of the revisions that contain the reference. Empty
     *   for a disabled reference, which no search follows.
     * @param Id\NodeId|null $origin
     *   the node the edge is derived from (Origins), when that is not $from.
     *   For example, the entity whose page URL leads to the target.
     * @param array<string, string> $props
     *   more edge props, each one of ReferenceEdgeProps::LISTS. EdgeSet merges
     *   these props in the same way as `field`. For example, the `region` of a
     *   block in a section.
     */
    public function __construct(
        public readonly Id\NodeId $from,
        public readonly Id\NodeId $to,
        public readonly string $relation,
        public readonly ?string $field,
        public readonly string $langcode,
        public readonly Bridge\Revision\RevisionStates $in,
        public readonly ?Id\NodeId $origin = null,
        public readonly array $props = [],
    ) {
    }

    /**
     * Gets the node the edge is derived from: the origin, or else the start of
     * the edge.
     */
    public function origin(): Id\NodeId
    {
        return $this->origin ?? $this->from;
    }

    public function id(): Edge\Edge
    {
        return Edge\Edge::of(new Node\Node($this->from), new Node\Node($this->to));
    }
}
