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
 * The properties are `type`, `kind` and `label` (DrupalNodePropsTrait), the
 * `bundle`, and the entity `entityType`, `entityId`, `uuid` and `present`
 * (EntityPropsTrait). For a revisionable entity, `hasForward` says whether the
 * entity has forward revisions.
 *
 * The listeners to CollectEntityPropsEvent add the other properties.
 */
final class EntityNodeProps implements Props\NodePropsInterface
{
    use BundlePropsTrait;
    use DrupalNodePropsTrait;
    use EntityPropsTrait;

    /**
     * Whether the entity has a revision newer than the default revision.
     *
     * Null for an entity that is not revisionable.
     */
    public ?bool $hasForward {
        get => $this->bool('hasForward');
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
