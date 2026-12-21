<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Entity;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryAggregateInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Entity\RevisionableInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\Language\LanguageInterface;

/**
 * Reads entity ids and revision ids.
 *
 * The ids are found by query, without loading entities. The entity type keys
 * (key(), revisionMetadataKey()) and the entity queries (query(),
 * aggregateQuery()) come from here too. The queries have no access check,
 * since the graph contains every entity, whoever builds the graph.
 *
 * An id is an int when the id field of the entity type is an integer field
 * (such as for nodes and media items), and a string otherwise (such as for
 * config entities, or content entities with string ids). Drupal returns ids as
 * strings when read from the database (`$entity->id()`, an entity query) and as
 * ints elsewhere. The ids are typed here before being compared or used as keys.
 */
final class EntityIds
{
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly EntityFieldManagerInterface $entityFieldManager,
    ) {
    }

    /**
     * Gets the id of an entity, or types an id of an entity type, as the id
     * field is typed.
     */
    public function id(string $entityTypeId, EntityInterface|int|string $entity): int|string
    {
        $id = $entity instanceof EntityInterface ? $entity->id() : $entity;
        if (!is_int($id) && !is_string($id)) {
            throw new \InvalidArgumentException(sprintf('The %s entity has no id yet', $entityTypeId));
        }

        return $this->typed($entityTypeId, 'id', $id);
    }

    /**
     * Gets the revision id of an entity, or types a revision id of an entity
     * type, as the revision field is typed.
     */
    public function revisionId(string $entityTypeId, RevisionableInterface|int|string $revision): int|string
    {
        $id = $revision instanceof RevisionableInterface ? $revision->getRevisionId() : $revision;
        if (!is_int($id) && !is_string($id)) {
            throw new \InvalidArgumentException(sprintf('The %s entity has no revision id yet', $entityTypeId));
        }

        return $this->typed($entityTypeId, 'revision', $id);
    }

    /**
     * Gets the ids of an entity type, one chunk at a time, in id order.
     *
     * Each chunk is one query for the ids after the last id of the previous
     * chunk. No more than one chunk of ids is in memory at once.
     *
     * @param positive-int $size
     *
     * @return \Generator<non-empty-list<int|string>>
     */
    public function chunks(string $entityTypeId, int $size): \Generator
    {
        $idKey = $this->key($entityTypeId, 'id');
        $last = null;
        do {
            $query = $this->query($entityTypeId)->sort($idKey)->range(0, $size);
            if (null !== $last) {
                $query->condition($idKey, $last, '>');
            }
            $ids = array_map(fn (int|string $id): int|string => $this->id($entityTypeId, $id), array_values(Bridge\Source\Load\QueryResults::ids($query)));
            if ([] === $ids) {
                return;
            }

            yield $ids;

            $last = array_last($ids);
        } while (count($ids) === $size);
    }

    /**
     * Gets every revision of each of these entities, in one query.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, non-empty-list<int|string>>
     *   entity id => revision ids, oldest first. The last revision id is the
     *   latest revision of the entity.
     */
    public function revisionIds(string $entityTypeId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $query = $this->query($entityTypeId)
            ->allRevisions()
            ->condition($this->key($entityTypeId, 'id'), $ids, 'IN')
            ->sort($this->key($entityTypeId, 'revision'));

        $revisionIds = [];
        foreach (Bridge\Source\Load\QueryResults::ids($query) as $revisionId => $id) {
            $revisionIds[$this->id($entityTypeId, $id)][] = $this->revisionId($entityTypeId, $revisionId);
        }

        return $revisionIds;
    }

    /**
     * Gets the default revision of each of these entities, and whether each
     * translation is published in that revision, in one query.
     *
     * The published flag is the field of the `published` entity key.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, array{revisionId: int|string, published: array<string, bool>|null}>
     *   entity id => the default revision id, and langcode => whether the
     *   translation is published. The flags are null for an entity type
     *   without the key.
     */
    public function defaultRevisions(string $entityTypeId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        $idKey = $this->key($entityTypeId, 'id');
        $defaults = [];
        if (!$entityType->hasKey('published')) {
            foreach (Bridge\Source\Load\QueryResults::ids($this->query($entityTypeId)->condition($idKey, $ids, 'IN')) as $revisionId => $id) {
                $defaults[$this->id($entityTypeId, $id)] = ['revisionId' => $this->revisionId($entityTypeId, $revisionId), 'published' => null];
            }

            return $defaults;
        }

        $revisionKey = $this->key($entityTypeId, 'revision');
        $publishedKey = $this->key($entityTypeId, 'published');
        $langcodeKey = $entityType->hasKey('langcode') ? $this->key($entityTypeId, 'langcode') : null;
        $query = $this->aggregateQuery($entityTypeId)
            ->condition($idKey, $ids, 'IN')
            ->groupBy($idKey)
            ->groupBy($revisionKey)
            ->groupBy($publishedKey);
        if (null !== $langcodeKey) {
            $query->groupBy($langcodeKey);
        }

        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $revisionId = $row[$revisionKey] ?? null;
            $langcode = null === $langcodeKey ? LanguageInterface::LANGCODE_NOT_SPECIFIED : $row[$langcodeKey] ?? null;
            if ((is_int($id) || is_string($id)) && (is_int($revisionId) || is_string($revisionId)) && is_string($langcode)) {
                $id = $this->id($entityTypeId, $id);
                $defaults[$id] ??= ['revisionId' => $this->revisionId($entityTypeId, $revisionId), 'published' => []];
                $defaults[$id]['published'][$langcode] = (bool) ($row[$publishedKey] ?? false);
            }
        }

        return $defaults;
    }

    /**
     * Gets the latest revision of each of these entities, in one query.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, int|string>
     *   entity id => latest revision id
     */
    public function latestRevisionIds(string $entityTypeId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $query = $this->query($entityTypeId)->latestRevision()->condition($this->key($entityTypeId, 'id'), $ids, 'IN');

        $latest = [];
        foreach (Bridge\Source\Load\QueryResults::ids($query) as $revisionId => $id) {
            $latest[$this->id($entityTypeId, $id)] = $this->revisionId($entityTypeId, $revisionId);
        }

        return $latest;
    }

    /**
     * Gets the newest revision that changed each translation of these
     * entities, in one query.
     *
     * Returns an empty array for an entity type that is not translatable, or
     * that does not store which translations a revision changed.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, array<string, int|string>>
     *   entity id => langcode => revision id
     */
    public function latestTranslationRevisionIds(string $entityTypeId, array $ids): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if ([] === $ids || !$entityType->isRevisionable() || !$entityType->isTranslatable() || !$entityType->hasKey('langcode') || !$entityType->hasKey('revision_translation_affected')) {
            return [];
        }
        $idKey = $this->key($entityTypeId, 'id');
        $revisionKey = $this->key($entityTypeId, 'revision');
        $langcodeKey = $this->key($entityTypeId, 'langcode');
        $query = $this->aggregateQuery($entityTypeId)
            ->allRevisions()
            ->condition($idKey, $ids, 'IN')
            ->condition($this->key($entityTypeId, 'revision_translation_affected'), 1)
            ->groupBy($idKey)
            ->groupBy($langcodeKey)
            ->aggregate($revisionKey, 'MAX');

        $latest = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $langcode = $row[$langcodeKey] ?? null;
            $revisionId = $row[$revisionKey . '_max'] ?? null;
            if ((is_int($id) || is_string($id)) && is_string($langcode) && (is_int($revisionId) || is_string($revisionId))) {
                $latest[$this->id($entityTypeId, $id)][$langcode] = $this->revisionId($entityTypeId, $revisionId);
            }
        }

        return $latest;
    }

    /**
     * Checks whether each translation of these entities is published, in one
     * query.
     *
     * The published flag is the field of the `published` entity key, as stored
     * in the default revision. Returns null for an entity type without the
     * key.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, array<string, bool>>|null
     *   entity id => langcode => whether the translation is published
     */
    public function publishedTranslations(string $entityTypeId, array $ids): ?array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if (!$entityType->hasKey('published')) {
            return null;
        }
        if ([] === $ids) {
            return [];
        }
        $idKey = $this->key($entityTypeId, 'id');
        $publishedKey = $this->key($entityTypeId, 'published');
        $langcodeKey = $entityType->hasKey('langcode') ? $this->key($entityTypeId, 'langcode') : null;
        $query = $this->aggregateQuery($entityTypeId)
            ->condition($idKey, $ids, 'IN')
            ->groupBy($idKey)
            ->groupBy($publishedKey);
        if (null !== $langcodeKey) {
            $query->groupBy($langcodeKey);
        }

        $published = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $langcode = null === $langcodeKey ? LanguageInterface::LANGCODE_NOT_SPECIFIED : $row[$langcodeKey] ?? null;
            if ((is_int($id) || is_string($id)) && is_string($langcode)) {
                $published[$this->id($entityTypeId, $id)][$langcode] = (bool) ($row[$publishedKey] ?? false);
            }
        }

        return $published;
    }

    /**
     * Gets the newest revision in which each translation of these entities is
     * published, in one query.
     *
     * A translation that no revision publishes is skipped. Returns an empty
     * array for an entity type that is not revisionable, or that has no
     * `published` entity key.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, array<string, int|string>>
     *   entity id => langcode => revision id
     */
    public function lastPublishedRevisionIds(string $entityTypeId, array $ids): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if ([] === $ids || !$entityType->isRevisionable() || !$entityType->hasKey('published')) {
            return [];
        }
        $idKey = $this->key($entityTypeId, 'id');
        $revisionKey = $this->key($entityTypeId, 'revision');
        $langcodeKey = $entityType->hasKey('langcode') ? $this->key($entityTypeId, 'langcode') : null;
        $query = $this->aggregateQuery($entityTypeId)
            ->allRevisions()
            ->condition($idKey, $ids, 'IN')
            ->condition($this->key($entityTypeId, 'published'), 1)
            ->groupBy($idKey)
            ->aggregate($revisionKey, 'MAX');
        if (null !== $langcodeKey) {
            $query->groupBy($langcodeKey);
        }

        $last = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $langcode = null === $langcodeKey ? LanguageInterface::LANGCODE_NOT_SPECIFIED : $row[$langcodeKey] ?? null;
            $revisionId = $row[$revisionKey . '_max'] ?? null;
            if ((is_int($id) || is_string($id)) && is_string($langcode) && (is_int($revisionId) || is_string($revisionId))) {
                $last[$this->id($entityTypeId, $id)][$langcode] = $this->revisionId($entityTypeId, $revisionId);
            }
        }

        return $last;
    }

    /**
     * Gets the revisions that changed a translation and did not publish the
     * translation, since the translation was last published, in one query.
     *
     * Only the revisions newer than the last published revision of the
     * translation are read. So the unpublished revisions from before the
     * translation was last published, such as the first drafts, cost nothing.
     *
     * An entity type that does not store which translations a revision changed
     * gets every such revision in which the translation is not published.
     * Returns an empty array for an entity type that is not revisionable, or
     * that has no `published` entity key.
     *
     * @param array<int|string, array<string, int|string>> $lastPublished
     *   entity id => langcode => the newest revision in which the translation
     *   is published (lastPublishedRevisionIds())
     *
     * @return array<int|string, array<string, list<int|string>>>
     *   entity id => langcode => revision ids
     */
    public function unpublishedRevisionIds(string $entityTypeId, array $lastPublished): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if ([] === $lastPublished || !$entityType->isRevisionable() || !$entityType->hasKey('published')) {
            return [];
        }
        $idKey = $this->key($entityTypeId, 'id');
        $revisionKey = $this->key($entityTypeId, 'revision');
        $langcodeKey = $entityType->hasKey('langcode') ? $this->key($entityTypeId, 'langcode') : null;
        $query = $this->aggregateQuery($entityTypeId)
            ->allRevisions()
            ->condition($this->key($entityTypeId, 'published'), 0)
            ->groupBy($idKey)
            ->groupBy($revisionKey);
        if (null !== $langcodeKey) {
            $query->groupBy($langcodeKey);
        }
        if ($entityType->isTranslatable() && $entityType->hasKey('revision_translation_affected')) {
            $query->condition($this->key($entityTypeId, 'revision_translation_affected'), 1);
        }
        $since = $query->orConditionGroup();
        foreach ($lastPublished as $id => $translations) {
            foreach ($translations as $langcode => $revisionId) {
                $translation = $query->andConditionGroup()
                    ->condition($idKey, $id)
                    ->condition($revisionKey, $revisionId, '>');
                if (null !== $langcodeKey) {
                    $translation->condition($langcodeKey, (string) $langcode);
                }
                $since->condition($translation);
            }
        }
        $query->condition($since);

        $unpublished = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            $langcode = null === $langcodeKey ? LanguageInterface::LANGCODE_NOT_SPECIFIED : $row[$langcodeKey] ?? null;
            $revisionId = $row[$revisionKey] ?? null;
            if ((is_int($id) || is_string($id)) && is_string($langcode) && (is_int($revisionId) || is_string($revisionId))) {
                $unpublished[$this->id($entityTypeId, $id)][$langcode][] = $this->revisionId($entityTypeId, $revisionId);
            }
        }

        return $unpublished;
    }

    /**
     * Gets the ids of the content entities with these uuids, in one query,
     * without loading the entities.
     *
     * The result skips a uuid that matches no entity, and a uuid of an entity
     * type that is not content or has no uuids.
     *
     * @param list<string> $uuids
     *
     * @return array<string, int|string>
     *   uuid => entity id
     */
    public function byUuid(string $entityTypeId, array $uuids): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId, false);
        if ([] === $uuids || !$entityType instanceof ContentEntityTypeInterface || !$entityType->hasKey('uuid')) {
            return [];
        }
        $idKey = $this->key($entityTypeId, 'id');
        $uuidKey = $this->key($entityTypeId, 'uuid');
        $query = $this->aggregateQuery($entityTypeId)
            ->condition($uuidKey, array_values(array_unique($uuids)), 'IN')
            ->groupBy($uuidKey)
            ->groupBy($idKey);

        $ids = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $uuid = $row[$uuidKey] ?? null;
            $id = $row[$idKey] ?? null;
            if (is_string($uuid) && (is_int($id) || is_string($id))) {
                $ids[$uuid] = $this->id($entityTypeId, $id);
            }
        }

        return $ids;
    }

    /**
     * Gets the ids of the content entities with these revisions, in one query,
     * without loading the entities.
     *
     * The result skips a revision id that matches no revision.
     *
     * @param list<int|string> $revisionIds
     *
     * @return array<int|string, int|string>
     *   revision id => entity id
     */
    public function byRevisionId(string $entityTypeId, array $revisionIds): array
    {
        if ([] === $revisionIds) {
            return [];
        }
        $query = $this->query($entityTypeId)
            ->allRevisions()
            ->condition($this->key($entityTypeId, 'revision'), array_values(array_unique($revisionIds)), 'IN');

        $ids = [];
        foreach (Bridge\Source\Load\QueryResults::ids($query) as $revisionId => $id) {
            $ids[$this->revisionId($entityTypeId, $revisionId)] = $this->id($entityTypeId, $id);
        }

        return $ids;
    }

    /**
     * Checks whether an entity type is a content entity type the site has.
     */
    public function isContent(string $entityTypeId): bool
    {
        return $this->entityTypeManager->getDefinition($entityTypeId, false) instanceof ContentEntityTypeInterface;
    }

    /**
     * Filters these ids to those of existing content entities, in one query,
     * without loading the entities.
     *
     * Returns no ids for an entity type that is not content.
     *
     * @param list<int|string> $ids
     *
     * @return list<int|string>
     *   the ids that exist, each once, typed as the id field is typed (id())
     */
    public function existing(string $entityTypeId, array $ids): array
    {
        if ([] === $ids || !$this->isContent($entityTypeId)) {
            return [];
        }
        $found = Bridge\Source\Load\QueryResults::ids($this->query($entityTypeId)
            ->condition($this->key($entityTypeId, 'id'), array_values(array_unique($ids)), 'IN'));

        return array_map(fn (int|string $id): int|string => $this->id($entityTypeId, $id), $found)
            |> array_values(...);
    }

    /**
     * Checks whether an entity type has an entity key (`langcode`, `owner`...).
     */
    public function hasKey(string $entityTypeId, string $key): bool
    {
        return $this->entityTypeManager->getDefinition($entityTypeId)->hasKey($key);
    }

    /**
     * Gets the field of an entity key, such as `nid` for the `id` key of nodes.
     *
     * @throws \LogicException
     *   when the entity type has no such key (hasKey())
     */
    public function key(string $entityTypeId, string $key): string
    {
        $field = $this->entityTypeManager->getDefinition($entityTypeId)->getKey($key);
        if (!is_string($field) || '' === $field) {
            throw new \LogicException(sprintf('The %s entity type has no %s key', $entityTypeId, $key));
        }

        return $field;
    }

    /**
     * Gets the field of a revision metadata key, such as `revision_uid` for the
     * `revision_user` key of nodes.
     *
     * Returns null when the entity type has no such key, or is not revisionable
     * or not content.
     */
    public function revisionMetadataKey(string $entityTypeId, string $key): ?string
    {
        $field = $this->revisionMetadataKeys($entityTypeId)[$key] ?? null;

        return is_string($field) && '' !== $field ? $field : null;
    }

    /**
     * Gets the fields of the revision metadata keys of an entity type, by key.
     *
     * Returns none for an entity type that is not revisionable or not content.
     *
     * @return array<string, string>
     */
    public function revisionMetadataKeys(string $entityTypeId): array
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if (!$entityType instanceof ContentEntityTypeInterface || !$entityType->isRevisionable()) {
            return [];
        }

        return array_filter($entityType->getRevisionMetadataKeys(), 'is_string');
    }

    /**
     * Gets the storage definition of a field of an entity type, or null when
     * the entity type has no such field.
     */
    public function fieldStorageDefinition(string $entityTypeId, string $field): ?FieldStorageDefinitionInterface
    {
        return $this->entityFieldManager->getFieldStorageDefinitions($entityTypeId)[$field] ?? null;
    }

    /**
     * Makes an entity query of a content or config entity type, with no access
     * check.
     */
    public function query(string $entityTypeId): QueryInterface
    {
        return $this->entityTypeManager->getStorage($entityTypeId)->getQuery()->accessCheck(false);
    }

    /**
     * Makes an aggregate entity query of an entity type, with no access check.
     */
    public function aggregateQuery(string $entityTypeId): QueryAggregateInterface
    {
        return $this->entityTypeManager->getStorage($entityTypeId)->getAggregateQuery()->accessCheck(false);
    }

    /**
     * Types an id as the field of an entity key is typed.
     *
     * The id is an int for an integer field of a content entity type, and a
     * string otherwise.
     */
    private function typed(string $entityTypeId, string $key, int|string $id): int|string
    {
        if (is_string($id) && ctype_digit($id) && $this->isInteger($entityTypeId, $key)) {
            return (int) $id;
        }
        if (is_int($id) && !$this->isInteger($entityTypeId, $key)) {
            return (string) $id;
        }

        return $id;
    }

    private function isInteger(string $entityTypeId, string $key): bool
    {
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        if (!$entityType instanceof ContentEntityTypeInterface || !$entityType->hasKey($key)) {
            return false;
        }

        return 'integer' === ($this->entityFieldManager->getBaseFieldDefinitions($entityTypeId)[$this->key($entityTypeId, $key)] ?? null)?->getType();
    }
}
