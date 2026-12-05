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

/**
 * The entity properties of a content or config entity node.
 *
 * The properties are `entityType`, `entityId`, `uuid`, and `present`, which
 * says the entity was loaded rather than only named by a reference.
 */
trait EntityPropsTrait
{
    public ?string $entityType {
        get => $this->string('entityType');
    }

    public ?string $entityId {
        get => $this->string('entityId');
    }

    /**
     * The entity, or null when the props have no `entityType` and `entityId`.
     */
    public ?Bridge\Entity\EntityId $entity {
        get => null === $this->entityType || null === $this->entityId ? null : Bridge\Entity\EntityId::of($this->entityType, $this->entityId);
    }

    public ?string $uuid {
        get => $this->string('uuid');
    }

    /**
     * True when the entity was loaded, or null when the entity was only named
     * (EntityNodeProps::forEntityId()).
     */
    public ?bool $present {
        get => $this->bool(Bridge\Node\EntityNodeInterface::PRESENT);
    }
}
