<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Revision;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Sql\SqlEntityStorageInterface;

/**
 * Finds the revision states of each revision of some entities, without loading
 * the revisions.
 *
 * For most entities, the states come from the revisions of the entity and
 * from the published flag of each translation (the `published` entity key).
 * An entity type without the flag is always published. In each language:
 *
 * - The default revision is current when the translation is published. A
 *   newer revision that changed the translation, such as a draft, is future.
 * - The newest revision is future when the translation is not published and
 *   never was published.
 * - The newest revision is past when that revision unpublished the
 *   translation. For example, an editor archives a page. When a newer
 *   revision changes the translation again, that newer revision is future.
 * - Every other revision is past.
 *
 * So an entity can have no current revision. Each translation is resolved
 * separately. For example, the default revision is current in English, where
 * the translation is published, and future in French, where the translation
 * was never published. Fields that are not translatable are current when any
 * translation is published, and otherwise follow the newest revision of the
 * entity.
 *
 * The published flag does not say whether a translation was published in a
 * revision that was later changed in place. An entity that was unpublished
 * without a new revision has no published revision, so the entity is future.
 *
 * An embedded entity, such as a paragraph, gets the states from the host
 * entity. (Entity Reference Revisions calls such an entity type composite.)
 * Each host revision references one revision of the embedded entity
 * (`target_revision_id`). A revision of the embedded entity has the states of
 * every host revision that references the revision. For example, a newer host
 * revision removes a paragraph. Only older host revisions reference the
 * paragraph, so the paragraph is past, although the paragraph has no newer
 * revision. The host may be embedded too (a paragraph in a paragraph). The
 * states of that host are found in the same way. An embedded entity without a
 * host uses the revisions of the embedded entity.
 *
 * The inline blocks of Layout Builder are not resolved here. Each inline
 * block revision is collected together with the host revision whose layout
 * contains the block revision (EntityGraphSource).
 *
 * Only the states that the graph records are returned. A revision in none of
 * those states is skipped.
 *
 * The revisions are read by query, for a chunk of entities at once
 * (EntityIds). The states of one entity are then found from the revisions of
 * that entity (EntityRevisions).
 *
 * @internal
 */
final readonly class RevisionResolver
{
    /**
     * The most levels of hosts that are followed up from an embedded entity.
     */
    private const MAX_DEPTH = 8;

    public function __construct(
        private EntityTypeManagerInterface $entityTypeManager,
        private Bridge\Entity\EntityIds $ids,
    ) {
    }

    /**
     * Finds the revision states of each revision of these entities.
     *
     * @param list<int|string> $ids
     *   entity ids of a revisionable entity type
     *
     * @return array<int|string, array<int|string, ResolvedRevision>>
     *   entity id => revision id => the states of the revision. Only revisions
     *   in a recorded state are listed.
     */
    public function resolve(string $entityTypeId, array $ids, RevisionStates $recorded): array
    {
        return $this->resolveAt($entityTypeId, $ids, $recorded, 0);
    }

    /**
     * Finds the revision states of entities of an entity type without
     * revisions.
     *
     * A published translation is current. A translation that is not published
     * is future, because nothing says whether the translation ever was
     * published. An entity type without a published flag is current.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, ResolvedRevision>
     *   entity id => the states of the entity. Only entities in a recorded
     *   state are listed.
     */
    public function resolveEntities(string $entityTypeId, array $ids, RevisionStates $recorded): array
    {
        $published = $this->ids->publishedTranslations($entityTypeId, $ids);
        if (null === $published) {
            // An entity type without a published flag is always published,
            // so every entity is current.
            $in = ResolvedRevision::of(RevisionStates::of(RevisionState::Current))->intersect($recorded);

            return $in->isEmpty() ? [] : array_fill_keys($ids, $in);
        }

        $states = [];
        foreach ($published as $id => $translations) {
            $in = EntityRevisions::unrevisioned($id, $translations)->ofDefault()->intersect($recorded);
            if (!$in->isEmpty()) {
                $states[$id] = $in;
            }
        }

        return $states;
    }

    /**
     * @param list<int|string> $ids
     *
     * @return array<int|string, array<int|string, ResolvedRevision>>
     */
    private function resolveAt(string $entityTypeId, array $ids, RevisionStates $recorded, int $depth): array
    {
        if ([] === $ids) {
            return [];
        }
        $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
        $typeField = $entityType->get('entity_revision_parent_type_field');
        $fieldNameField = $entityType->get('entity_revision_parent_field_name_field');
        if (!is_string($typeField) || !is_string($fieldNameField) || $depth >= self::MAX_DEPTH) {
            return $this->fromEntityRevisions($entityTypeId, $ids, $recorded);
        }

        $states = [];
        $hostless = [];
        foreach ($this->groupByHostField($entityTypeId, $ids, $typeField, $fieldNameField) as [$hostTypeId, $hostField, $embedded]) {
            $references = null === $hostTypeId || null === $hostField ? null : $this->hostReferences($hostTypeId, $hostField, $entityTypeId, $embedded);
            if (null === $references) {
                array_push($hostless, ...$embedded);
                continue;
            }

            $hostIds = array_column($references, 0) |> array_unique(...) |> array_values(...);
            $revisionable = $this->entityTypeManager->getDefinition($hostTypeId)->isRevisionable();
            $hostRevisions = $revisionable ? $this->resolveAt($hostTypeId, $hostIds, $recorded, $depth + 1) : [];
            $hostEntities = $revisionable ? [] : $this->resolveEntities($hostTypeId, $hostIds, $recorded);
            foreach ($references as [$hostId, $hostRevisionId, $id, $revisionId]) {
                // The host revision id is null when the host entity type has
                // no revisions. Such a host has one set of states.
                $in = null === $hostRevisionId ? $hostEntities[$hostId] ?? null : $hostRevisions[$hostId][$hostRevisionId] ?? null;
                if (null !== $in) {
                    $states[$id][$revisionId] = isset($states[$id][$revisionId]) ? $states[$id][$revisionId]->with($in) : $in;
                }
            }
        }

        return $states + $this->fromEntityRevisions($entityTypeId, $hostless, $recorded);
    }

    /**
     * Finds the states from the revisions of the entities.
     *
     * @param list<int|string> $ids
     *
     * @return array<int|string, array<int|string, ResolvedRevision>>
     */
    private function fromEntityRevisions(string $entityTypeId, array $ids, RevisionStates $recorded): array
    {
        if ([] === $ids) {
            return [];
        }
        $every = $recorded->has(RevisionState::Past) ? $this->ids->revisionIds($entityTypeId, $ids) : null;
        $past = ResolvedRevision::of(RevisionStates::of(RevisionState::Past));

        $states = [];
        foreach ($this->entityRevisions($entityTypeId, $ids, $recorded, $every) as $id => $revisions) {
            $resolved = $revisions->states();
            // Every other revision of the entity is past.
            foreach ($every[$id] ?? [] as $revisionId) {
                $resolved[$revisionId] ??= $past;
            }
            $resolved = array_map(static fn (ResolvedRevision $in): ResolvedRevision => $in->intersect($recorded), $resolved);
            $states[$id] = array_filter($resolved, static fn (ResolvedRevision $in): bool => !$in->isEmpty());
        }

        return $states;
    }

    /**
     * Reads the revisions that decide the states of each entity.
     *
     * Only the default revision can be current. So when the graph records
     * neither past nor future revisions, only the default revision and the
     * published flags are read, in one query. Each entity then has no newer
     * revision, and each translation that is not published has no recorded
     * state.
     *
     * @param list<int|string> $ids
     * @param array<int|string, non-empty-list<int|string>>|null $every
     *   entity id => every revision id, oldest first. Null when the graph does
     *   not record past revisions, so the revisions were not read.
     *
     * @return array<int|string, EntityRevisions>
     *   by entity id. An entity that does not exist is skipped.
     */
    private function entityRevisions(string $entityTypeId, array $ids, RevisionStates $recorded, ?array $every): array
    {
        $defaults = $this->ids->defaultRevisions($entityTypeId, $ids);
        $latest = match (true) {
            null !== $every => array_map(static fn (array $revisionIds): int|string => array_last($revisionIds), $every),
            $recorded->has(RevisionState::Future) => $this->ids->latestRevisionIds($entityTypeId, $ids),
            default => [],
        };
        $drafted = [];
        $unpublished = [];
        foreach ($defaults as $id => ['revisionId' => $revisionId, 'published' => $published]) {
            if (($latest[$id] ?? $revisionId) !== $revisionId) {
                $drafted[] = $id;
            }
            if (in_array(false, $published ?? [], true)) {
                $unpublished[] = $id;
            }
        }
        $newest = $this->ids->latestTranslationRevisionIds($entityTypeId, $drafted);
        // A translation that is not published is past or future. The revisions
        // of the entity say which, so the revisions are read only when the
        // graph records one of those states.
        $lastPublished = $recorded->has(RevisionState::Past) || $recorded->has(RevisionState::Future)
            ? $this->ids->lastPublishedRevisionIds($entityTypeId, $unpublished)
            : [];
        $unpublishedSince = $this->ids->unpublishedRevisionIds($entityTypeId, $lastPublished);

        $revisions = [];
        foreach ($defaults as $id => ['revisionId' => $revisionId, 'published' => $published]) {
            $revisions[$id] = EntityRevisions::of(
                default: $revisionId,
                latest: $latest[$id] ?? $revisionId,
                published: $published,
                newest: $newest[$id] ?? [],
                lastPublished: $lastPublished[$id] ?? [],
                unpublished: $unpublishedSince[$id] ?? [],
            );
        }

        return $revisions;
    }

    /**
     * Groups embedded entities by host entity type and host field.
     *
     * @param list<int|string> $ids
     *
     * @return list<array{0: string|null, 1: string|null, 2: list<int|string>}>
     *   the host entity type, the host field, and the embedded entity ids. The
     *   type or field is null for entities with no host.
     */
    private function groupByHostField(string $entityTypeId, array $ids, string $typeField, string $fieldNameField): array
    {
        $idKey = $this->ids->key($entityTypeId, 'id');
        $query = $this->ids->aggregateQuery($entityTypeId)
            ->condition($idKey, $ids, 'IN')
            ->groupBy($idKey)
            ->groupBy($typeField)
            ->groupBy($fieldNameField);

        $groups = [];
        $found = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $id = $row[$idKey] ?? null;
            if (!is_int($id) && !is_string($id)) {
                continue;
            }
            $id = $this->ids->id($entityTypeId, $id);
            $type = $row[$typeField] ?? null;
            $field = $row[$fieldNameField] ?? null;
            $key = (is_string($type) ? $type : '') . "\0" . (is_string($field) ? $field : '');
            $groups[$key] ??= [is_string($type) && '' !== $type ? $type : null, is_string($field) && '' !== $field ? $field : null, []];
            $groups[$key][2][] = $id;
            $found[] = $id;
        }
        $missing = array_diff($ids, $found);
        if ([] !== $missing) {
            $groups["\0"] ??= [null, null, []];
            array_push($groups["\0"][2], ...array_values($missing));
        }

        return array_values($groups);
    }

    /**
     * Finds the host revisions that reference these embedded entities, and the
     * embedded revision that each host revision references.
     *
     * Returns null when the host field stores no target revision. For example,
     * the host entity type or the field no longer exists.
     *
     * @param string $entityTypeId
     *   the embedded entity type
     * @param list<int|string> $ids
     *   the embedded entity ids
     *
     * @return list<array{0: int|string, 1: int|string|null, 2: int|string, 3: int|string}>|null
     *   the host entity id, the host revision id (null for a host that is not
     *   revisionable), the embedded entity id and the embedded revision id
     */
    private function hostReferences(string $hostTypeId, string $hostField, string $entityTypeId, array $ids): ?array
    {
        $hostType = $this->entityTypeManager->getDefinition($hostTypeId, false);
        $storage = null === $hostType ? null : $this->entityTypeManager->getStorage($hostTypeId);
        // The fields are read only for an entity type that exists and is
        // stored in SQL tables.
        if (null === $hostType || !$storage instanceof SqlEntityStorageInterface) {
            return null;
        }
        $definition = $this->ids->fieldStorageDefinition($hostTypeId, $hostField);
        if (null === $definition?->getPropertyDefinition('target_revision_id')) {
            return null;
        }
        $mapping = $storage->getTableMapping();
        $targetColumn = $mapping->getFieldColumnName($definition, 'target_id');
        $targetRevisionColumn = $mapping->getFieldColumnName($definition, 'target_revision_id');

        $idKey = $this->ids->key($hostTypeId, 'id');
        $revisionKey = $hostType->isRevisionable() ? $this->ids->key($hostTypeId, 'revision') : null;
        $query = $this->ids->aggregateQuery($hostTypeId)
            ->condition($hostField . '.target_id', $ids, 'IN')
            ->groupBy($idKey)
            ->groupBy($hostField . '.target_id')
            ->groupBy($hostField . '.target_revision_id');
        if (null !== $revisionKey) {
            $query->allRevisions()->groupBy($revisionKey);
        }

        $references = [];
        foreach (Bridge\Source\Load\QueryResults::rows($query->execute()) as $row) {
            $hostId = $row[$idKey] ?? null;
            $hostRevisionId = null === $revisionKey ? null : $row[$revisionKey] ?? null;
            $id = $row[$targetColumn] ?? null;
            $revisionId = $row[$targetRevisionColumn] ?? null;
            if ((!is_int($hostId) && !is_string($hostId)) || (!is_int($id) && !is_string($id)) || (!is_int($revisionId) && !is_string($revisionId))) {
                continue;
            }
            if (null !== $revisionKey && !is_int($hostRevisionId) && !is_string($hostRevisionId)) {
                continue;
            }
            $references[] = [
                $this->ids->id($hostTypeId, $hostId),
                null === $hostRevisionId ? null : $this->ids->revisionId($hostTypeId, $hostRevisionId),
                $this->ids->id($entityTypeId, $id),
                $this->ids->revisionId($entityTypeId, $revisionId),
            ];
        }

        return $references;
    }
}
