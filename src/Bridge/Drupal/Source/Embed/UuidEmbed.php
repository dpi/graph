<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Embed;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Bridge\Drupal\Source\Edge\EdgeSet;
use Dpi\Graph\Id;

/**
 * An entity embedded in a text field by uuid.
 *
 * The embed is found in one language of a revision. The embed becomes an edge
 * once the entity id is known.
 *
 * @internal
 */
final readonly class UuidEmbed
{
    /**
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL for a field that is not
     *   translatable
     */
    public function __construct(
        public Id\NodeId $from,
        public string $entityType,
        public string $uuid,
        public string $field,
        public string $langcode,
        public bool $default,
        public bool $latest,
        public bool $past = false,
        public ?bool $forward = null,
    ) {
    }

    /**
     * Makes the edge to the embedded entity, originating from $this->from.
     */
    public function edge(int|string $id): Bridge\Source\Edge\DrupalEntityReferenceEdge
    {
        return $this->edgeTo(Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of($this->entityType, $id)));
    }

    /**
     * Makes the edge to a node of the embedded entity.
     *
     * The node is the entity node. When no entity has the uuid, the node is the
     * missing entity node (MissingEntityNode).
     */
    public function edgeTo(Id\NodeId $to): Bridge\Source\Edge\DrupalEntityReferenceEdge
    {
        return new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $this->from,
            to: $to,
            relation: Bridge\Source\Edge\Relation::EMBED,
            field: $this->field,
            langcode: $this->langcode,
            default: $this->default,
            latest: $this->latest,
            past: $this->past,
            forward: $this->forward,
        );
    }
}
