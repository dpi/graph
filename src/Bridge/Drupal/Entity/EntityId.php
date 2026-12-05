<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Entity;

use Drupal\Core\Entity\EntityInterface;

/**
 * An entity known by entity type and id, without loading the entity.
 *
 * For example, `node` `12`. EntityIdRepository keeps one object per entity
 * while any code references the id
 *
 * Two ids are the same entity exactly when both are the same object. Compare ids
 * with `===`, and key maps by id with \WeakMap. Key a map by the id string
 * where the map must keep the keys.
 *
 * The id is a string, as in a node id, so `12` and `'12'` are one entity.
 * EntityIds types the id as the entity id field is typed, where the id meets a
 * query.
 *
 * An EntityId names an entity, but does not say the entity exists. Making an id
 * does not check the entity type or the storage. The id may be of an entity
 * deleted since, of one never created (such as a missing reference target, or
 * an id from a path or a menu link), or of an entity type the site does not
 * have. Load the entity to find out.
 *
 * Only of() and fromEntity() make an EntityId. An EntityId is not cloned or
 * serialized, since a copy would be a second object for the same entity.
 */
final class EntityId implements \Stringable
{
    /**
     * @internal EntityIdRepository makes entity ids
     */
    private function __construct(
        public readonly string $entityTypeId,
        public readonly string $id,
    ) {
    }

    /**
     * Gets the id of the entity with this entity type and id, whether or not the entity exists.
     *
     * An int id is converted to a string.
     *
     * @throws \InvalidArgumentException
     *   when the entity type or the id is empty
     */
    public static function of(string $entityTypeId, int|string $id): self
    {
        $id = (string) $id;
        if ('' === $entityTypeId || '' === $id) {
            throw new \InvalidArgumentException(sprintf('An entity id needs an entity type and an id, got "%s" "%s"', $entityTypeId, $id));
        }

        return EntityIdRepository::get($entityTypeId, $id);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the entity has no id yet
     */
    public static function fromEntity(EntityInterface $entity): self
    {
        $id = $entity->id();
        if (!is_int($id) && !is_string($id)) {
            throw new \InvalidArgumentException(sprintf('The %s entity has no id yet', $entity->getEntityTypeId()));
        }

        return self::of($entity->getEntityTypeId(), $id);
    }

    /**
     * Gets the id as `entity_type:id`, such as `node:12`.
     */
    public function __toString(): string
    {
        return $this->entityTypeId . ':' . $this->id;
    }

    public function __destruct()
    {
        EntityIdRepository::forget($this);
    }

    private function __clone()
    {
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new \LogicException(sprintf('An EntityId is not serialized, as a copy would be a second object for "%s": serialize its entity type and id', $this));
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('An EntityId is not unserialized: EntityId::of() its entity type and id');
    }
}
