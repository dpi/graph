<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;

/**
 * The properties of a content entity node (DrupalEntityNode).
 *
 * The listeners to CollectEntityPropsEvent add the other properties.
 */
final class EntityNodeProps implements Props\NodePropsInterface
{
    use BundlePropsTrait;
    use DrupalNodePropsTrait;
    use EntityPropsTrait;

    /**
     * Checks whether the entity has a past revision (RevisionState::Past).
     *
     * Null when the graph does not record past revisions, and for an entity
     * without revision states.
     */
    public ?bool $hasPast {
        get => $this->bool(self::stateProp(Bridge\Revision\RevisionState::Past));
    }

    /**
     * Checks whether the entity has a current revision
     * (RevisionState::Current).
     *
     * False for an entity that the site does not show in any language, such as
     * an entity that was never published. Null for an entity without revision
     * states.
     */
    public ?bool $hasCurrent {
        get => $this->bool(self::stateProp(Bridge\Revision\RevisionState::Current));
    }

    /**
     * Checks whether the entity has a future revision (RevisionState::Future).
     *
     * Null when the graph does not record future revisions, and for an entity
     * without revision states.
     */
    public ?bool $hasFuture {
        get => $this->bool(self::stateProp(Bridge\Revision\RevisionState::Future));
    }

    /**
     * Gets the name of the node prop that says whether an entity has a
     * revision in a state, such as `hasPast`.
     */
    public static function stateProp(Bridge\Revision\RevisionState $state): string
    {
        return match ($state) {
            Bridge\Revision\RevisionState::Past => 'hasPast',
            Bridge\Revision\RevisionState::Current => 'hasCurrent',
            Bridge\Revision\RevisionState::Future => 'hasFuture',
        };
    }

    /**
     * Makes the entity node properties that an entity id gives: `type`,
     * `entityType` and `entityId`.
     *
     * A source that leads to an entity without loading the entity gives the
     * entity node these properties. The edges of the source to the entity then
     * have a node to lead to.
     *
     * The properties never have `present`, since only a loaded entity is
     * present.
     *
     * @see Bridge\Node\DrupalEntityNode::idProps()
     */
    public static function forEntityId(Bridge\Entity\EntityId $entity): self
    {
        return new self(values: ['type' => $entity->entityTypeId, 'entityType' => $entity->entityTypeId, 'entityId' => $entity->id]);
    }
}
