<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Entity;

/**
 * Stores one EntityId per entity.
 *
 * The one EntityId of each entity type and id is stored as a weak reference.
 * An id is kept for as long as any code references the id. Once no code does,
 * the id is forgotten, and made again the next time the id is asked for.
 *
 * There is one repository per process, since an entity is one object only when
 * every id comes from the same repository.
 *
 * Only ids are stored, not entities. Entity storage is never read, so an id
 * stored here does not mean the entity exists.
 *
 * @internal
 */
final class EntityIdRepository
{
    /**
     * @var array<string, \WeakReference<EntityId>>
     *   keyed by the entity type and id
     */
    private static array $ids = [];

    /**
     * @var (\Closure(string, string): EntityId)|null
     */
    private static ?\Closure $make = null;

    /**
     * Gets the id of an entity.
     *
     * Returns the existing object while code still references one, or else a
     * new object. The id is not checked against storage.
     */
    public static function get(string $entityTypeId, string $id): EntityId
    {
        $key = self::key($entityTypeId, $id);
        $entityId = (self::$ids[$key] ?? null)?->get();
        if (null === $entityId) {
            self::$make ??= \Closure::bind(
                closure: static fn (string $entityTypeId, string $id): EntityId => new EntityId(
                    entityTypeId: $entityTypeId,
                    id: $id,
                ),
                newThis: null,
                newScope: EntityId::class,
            );
            $entityId = (self::$make)($entityTypeId, $id);
            self::$ids[$key] = \WeakReference::create($entityId);
        }

        return $entityId;
    }

    /**
     * Counts the stored ids.
     */
    public static function count(): int
    {
        return count(self::$ids);
    }

    /**
     * @internal EntityId::__destruct() calls this to forget an id that no code references any more
     */
    public static function forget(EntityId $entityId): void
    {
        $key = self::key($entityId->entityTypeId, $entityId->id);
        // while the id is destructed, the weak reference still points to the id
        $stored = (self::$ids[$key] ?? null)?->get();
        if (null === $stored || $stored === $entityId) {
            unset(self::$ids[$key]);
        }
    }

    private static function key(string $entityTypeId, string $id): string
    {
        return strlen($entityTypeId) . ':' . $entityTypeId . $id;
    }
}
