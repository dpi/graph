<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched once per entity type, before the entities are loaded.
 *
 * Listeners add the nodes that belong to the entity type as a whole, not to
 * one entity. For example, the bundle nodes (BundleListener), the display mode
 * and display nodes (EntityDisplayConfigListener), or the front page
 * (FrontPageListener).
 *
 * The nodes are yielded before the first chunk of entities. Then edges from
 * the entities (CollectRevisionEvent) can lead to the nodes. The event is
 * dispatched even when the entity type has no entities.
 */
final class EntityTypeLoadingEvent extends Event
{
    /**
     * @param string $entityTypeId
     *   the entity type that is about to be loaded, such as `node`
     */
    public function __construct(
        public readonly Bridge\Source\Load\EntityGraphLoad $load,
        public readonly string $entityTypeId,
    ) {
    }

    /**
     * Adds a node that belongs to the entity type as a whole.
     *
     * @param Id\NodeId|null $origin
     *   the node that this node is derived from, such as the front page for
     *   the front page URLs. Null when the node is the origin.
     */
    public function addNode(Node\NodeInterface $node, Props\NodePropsInterface $props, ?Id\NodeId $origin = null): void
    {
        $this->load->addNode($node, $props, $origin);
    }
}
