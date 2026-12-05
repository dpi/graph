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
 * A set of entity ids, each entity once.
 *
 * The ids are kept in the order first added. Adding an id already in the set
 * changes nothing. For example, `node` `1` and `node` `'1'` are one entity, so
 * the set contains the id once.
 *
 * As an array, an id is added with `$set[] = $id`, and is found or removed by
 * the entity id or the `entity_type:id` string: `isset($set['node:12'])`,
 * `$set['node:12']`, `unset($set[$id])`.
 *
 * @implements \IteratorAggregate<int, EntityId>
 * @implements \ArrayAccess<EntityId|string, EntityId>
 */
final class EntityIdSet implements \IteratorAggregate, \Countable, \ArrayAccess
{
    /**
     * @var array<string, EntityId>
     *   "entity type:id" => entity id
     */
    private array $drupalEntities = [];

    private function __construct()
    {
    }

    /**
     * Makes a set of these entity ids, each entity once.
     *
     * @param iterable<EntityId> $drupalEntities
     */
    public static function of(iterable $drupalEntities = []): self
    {
        $set = new self();
        foreach ($drupalEntities as $drupalEntity) {
            $set->add($drupalEntity);
        }

        return $set;
    }

    /**
     * Makes a set of the entity ids yielded by a callable, each entity once.
     *
     * The callable is given the set being made. Each yielded id is added to the
     * set before the callable resumes, so the callable can check contains() to
     * skip an entity already found. For example:
     *
     * ```php
     * EntityIdSet::collect(function (EntityIdSet $found): \Generator {
     *     foreach ($entities as $entity) {
     *         $id = EntityId::fromEntity($entity);
     *         if (!$found->contains($id)) {
     *             yield $id;
     *         }
     *     }
     * });
     * ```
     *
     * @param callable(self): iterable<mixed> $collect
     *
     * @throws \UnexpectedValueException
     *   when the callable yields a value that is not an EntityId
     */
    public static function collect(callable $collect): self
    {
        $set = new self();
        foreach ($collect($set) as $drupalEntity) {
            if (!$drupalEntity instanceof EntityId) {
                throw new \UnexpectedValueException(sprintf('An entity id set collects EntityId values, got %s', get_debug_type($drupalEntity)));
            }
            $set->add($drupalEntity);
        }

        return $set;
    }

    /**
     * Adds an entity id to the set, unless the set already contains the id.
     */
    public function add(EntityId $drupalEntity): void
    {
        $this->drupalEntities[(string) $drupalEntity] ??= $drupalEntity;
    }

    public function contains(EntityId $drupalEntity): bool
    {
        return isset($this->drupalEntities[(string) $drupalEntity]);
    }

    /**
     * Groups the ids by entity type.
     *
     * A storage can load each group in one go. For example,
     * `['node' => ['1', '2'], 'media' => ['1']]`.
     *
     * @return array<string, list<string>>
     */
    public function byType(): array
    {
        $ids = [];
        foreach ($this->drupalEntities as $drupalEntity) {
            $ids[$drupalEntity->entityTypeId][] = $drupalEntity->id;
        }

        return $ids;
    }

    /**
     * Gets the entity ids in the order first added.
     *
     * @return list<EntityId>
     */
    public function toList(): array
    {
        return array_values($this->drupalEntities);
    }

    /**
     * @return \Generator<int, EntityId>
     */
    public function getIterator(): \Generator
    {
        yield from $this->toList();
    }

    /**
     * @return int<0, max>
     */
    public function count(): int
    {
        return count($this->drupalEntities);
    }

    /**
     * Checks whether the set contains an entity id, given as an `EntityId` or
     * as an `entity_type:id` string such as `node:12`.
     *
     * @param EntityId|string $offset
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->drupalEntities[(string) $offset]);
    }

    /**
     * Gets an entity id in the set, given as an `EntityId` or as an
     * `entity_type:id` string such as `node:12`.
     *
     * @param EntityId|string $offset
     *
     * @throws \OutOfBoundsException
     *   when the set does not contain the entity id
     */
    public function offsetGet(mixed $offset): EntityId
    {
        return $this->drupalEntities[(string) $offset] ?? throw new \OutOfBoundsException(sprintf('The set does not contain the entity id "%s"', $offset));
    }

    /**
     * Adds an entity id to the set with `$set[] = $id`.
     *
     * @param EntityId|string|null $offset
     * @param EntityId $value
     *
     * @throws \LogicException
     *   when an offset is given, such as `$set['node:12'] = $id`
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (null !== $offset) {
            throw new \LogicException('An entity id is added to the set with $set[] = $id, without an offset');
        }
        $this->add($value);
    }

    /**
     * Removes an entity id from the set, given as an `EntityId` or as an
     * `entity_type:id` string such as `node:12`.
     *
     * @param EntityId|string $offset
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->drupalEntities[(string) $offset]);
    }
}
