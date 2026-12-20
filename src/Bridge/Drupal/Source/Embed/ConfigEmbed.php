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
 * A config entity embedded in a text field, by uuid or by id.
 *
 * The embed is found in one language of a revision. The embed becomes an edge,
 * and a separate node once the entity is loaded.
 *
 * @internal
 */
final readonly class ConfigEmbed
{
    /**
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL for a field that is not
     *   translatable
     */
    public function __construct(
        public Id\NodeId $from,
        public Bridge\Html\EmbeddedEntity $embed,
        public string $field,
        public string $langcode,
        public bool $default,
        public bool $latest,
        public bool $past = false,
        public ?bool $forward = null,
    ) {
    }

    /**
     * Makes the edge to the embedded config entity, with this id.
     */
    public function edge(string $id): Bridge\Source\Edge\DrupalEntityReferenceEdge
    {
        return new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $this->from,
            to: Bridge\Node\DrupalConfigEntityNode::for(Bridge\Entity\EntityId::of($this->embed->entityType, $id)),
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
