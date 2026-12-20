<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Drupal\Core\Entity\ContentEntityInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a chunk of entities of one type has been loaded, before
 * the entities are collected.
 *
 * Listeners name the entities of the chunk that have an owner (setOwned()). An
 * owned entity belongs to another entity, such as an inline block that belongs
 * to the entity whose layout contains the block. The owned entity is collected
 * with the revisions of the owner (CollectRevisionEvent::ownRevision()). So in
 * this chunk, only the node of an owned entity is added.
 */
final class ChunkLoadedEvent extends Event
{
    /**
     * @var array<string, true>
     *   the owned entities, by entity id
     */
    private array $owned = [];

    /**
     * @param string $entityTypeId
     *   the entity type of the chunk, such as `node`
     * @param list<ContentEntityInterface> $entities
     *   the default revision of each entity of the chunk
     */
    public function __construct(
        public readonly string $entityTypeId,
        public readonly array $entities,
    ) {
    }

    /**
     * Names an entity of the chunk that is collected with an owner.
     */
    public function setOwned(ContentEntityInterface $entity): void
    {
        $this->owned[(string) $entity->id()] = true;
    }

    /**
     * Checks whether a listener named the entity as owned (setOwned()).
     */
    public function isOwned(ContentEntityInterface $entity): bool
    {
        return isset($this->owned[(string) $entity->id()]);
    }
}
