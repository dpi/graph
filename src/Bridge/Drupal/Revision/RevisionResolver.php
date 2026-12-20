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
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Finds the revision states of each revision of some entities, without loading
 * the revisions.
 *
 * For most entities, the states come from the revisions of the entity:
 *
 * - The default revision is default. The default revision is also latest when
 *   the entity has no forward revision (a draft newer than the default
 *   revision).
 * - The latest revision is latest, when newer than the default revision.
 * - Every other revision is past.
 *
 * Each translation has a latest revision too. That is the newest revision that
 * changed the translation, when newer than the default revision. Otherwise the
 * default revision is the latest revision of the translation. For example, an
 * entity has a French draft and then a newer English draft. The French draft
 * is latest in French, the English draft is latest in English, and the default
 * revision is latest in every language without a draft. Fields that are not
 * translatable are latest in the latest revision of the entity.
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

            $revisionable = $this->entityTypeManager->getDefinition($hostTypeId)->isRevisionable();
            $hostIds = array_column($references, 0) |> array_unique(...) |> array_values(...);
            $hostStates = $revisionable ? $this->resolveAt($hostTypeId, $hostIds, $recorded, $depth + 1) : [];
            foreach ($references as [$hostId, $hostRevisionId, $id, $revisionId]) {
                $in = $revisionable
                    ? $hostStates[$hostId][$hostRevisionId ?? ''] ?? ResolvedRevision::none()
                    : ResolvedRevision::of(RevisionStates::of(RevisionState::Default, RevisionState::Latest))->intersect($recorded);
                if (!$in->isEmpty()) {
                    $states[$id][$revisionId] = ($states[$id][$revisionId] ?? ResolvedRevision::none())->with($in);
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
        $idKey = $this->ids->key($entityTypeId, 'id');
        $latest = $this->ids->latestRevisionIds($entityTypeId, $ids);
        $past = $recorded->has(RevisionState::Past)
            ? Bridge\Source\Load\QueryResults::ids($this->ids->query($entityTypeId)->allRevisions()->condition($idKey, $ids, 'IN'))
            : [];
        /** @var array<int|string, int|string> $defaults entity id => default revision id */
        $defaults = [];
        foreach (Bridge\Source\Load\QueryResults::ids($this->ids->query($entityTypeId)->condition($idKey, $ids, 'IN')) as $revisionId => $id) {
            $defaults[$this->ids->id($entityTypeId, $id)] = $this->ids->revisionId($entityTypeId, $revisionId);
        }
        $drafted = array_filter(array_keys($defaults), static fn (int|string $id): bool => ($latest[$id] ?? $defaults[$id]) !== $defaults[$id]) |> array_values(...);
        $translations = $recorded->has(RevisionState::Latest) ? $this->ids->latestTranslationRevisionIds($entityTypeId, $drafted) : [];

        $states = [];
        foreach ($defaults as $id => $revisionId) {
            $latestRevisionId = $latest[$id] ?? $revisionId;
            if ($latestRevisionId === $revisionId) {
                $states[$id][$revisionId] = ResolvedRevision::of(RevisionStates::of(RevisionState::Default, RevisionState::Latest));
                continue;
            }
            $states[$id][$revisionId] = ResolvedRevision::of(RevisionStates::of(RevisionState::Default));
            // The languages each revision is latest in, by revision id.
            $languages = [(string) $latestRevisionId => [Bridge\Source\Edge\EdgeSet::LANGCODE_ALL]];
            foreach ($translations[$id] ?? [] as $langcode => $changed) {
                $languages[(string) (self::isNewer($changed, than: $revisionId) ? $changed : $revisionId)][] = $langcode;
            }
            if (1 === count($languages)) {
                // Every language has the same latest revision.
                $states[$id][$latestRevisionId] = ResolvedRevision::of(RevisionStates::of(RevisionState::Latest), forward: null);
                continue;
            }
            foreach ($languages as $in => $langcodes) {
                $in = $this->ids->revisionId($entityTypeId, $in);
                $states[$id][$in] = $in === $revisionId
                    ? ResolvedRevision::of(RevisionStates::of(RevisionState::Default, RevisionState::Latest), latest: $langcodes)
                    : ResolvedRevision::of(RevisionStates::of(RevisionState::Latest), latest: $langcodes, forward: $langcodes);
            }
        }
        foreach ($past as $revisionId => $id) {
            $id = $this->ids->id($entityTypeId, $id);
            $revisionId = $this->ids->revisionId($entityTypeId, $revisionId);
            if (isset($states[$id]) && !isset($states[$id][$revisionId])) {
                $states[$id][$revisionId] = ResolvedRevision::of(RevisionStates::of(RevisionState::Past));
            }
        }

        foreach ($states as $id => $revisions) {
            $revisions = array_map(static fn (ResolvedRevision $in): ResolvedRevision => $in->intersect($recorded), $revisions);
            $states[$id] = array_filter($revisions, static fn (ResolvedRevision $in): bool => !$in->isEmpty());
        }

        return $states;
    }

    /**
     * Checks whether a revision is newer than another revision of the entity.
     */
    private static function isNewer(int|string $revisionId, int|string $than): bool
    {
        return is_int($revisionId) && is_int($than) ? $revisionId > $than : $revisionId !== $than;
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
        $definition = $this->ids->fieldStorageDefinition($hostTypeId, $hostField);
        if (null === $hostType || !$storage instanceof SqlEntityStorageInterface || !$definition instanceof FieldStorageDefinitionInterface || null === $definition->getPropertyDefinition('target_revision_id')) {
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
