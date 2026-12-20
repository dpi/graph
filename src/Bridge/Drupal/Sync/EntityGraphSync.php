<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Sync;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Updates the graph for one origin, without requiring a full reseeding.
 *
 * The graph is updated after an entity is created, changed or deleted. One
 * origin of another source (OriginSourceInterface) is also updated after the
 * origin changes, such as the usage of a file. Each update uses the
 * dpi/graph-core Sync, with the Manifest, a Snapshot, and the Plan between the
 * two.
 *
 * Only what is found from the entity itself is updated, not what is found once
 * for the whole site.
 */
final class EntityGraphSync
{
    /**
     * The most levels of children that are followed down from an entity.
     */
    private const MAX_DEPTH = 8;

    /**
     * The most parents in one query for children.
     */
    private const PARENTS_PER_QUERY = 500;

    /**
     * @param iterable<Source\GraphSourceInterface> $sources
     *   the sources. The sources that give the manifest of an origin
     *   (OriginSourceInterface) are synced.
     */
    public function __construct(
        private readonly Bridge\Source\EntityGraphSource $entities,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        #[AutowireIterator(DependencyInjection\GraphServiceRegistrar::SOURCE_TAG)]
        private readonly iterable $sources = [],
    ) {
    }

    /**
     * Checks whether entities of this type are in the graph, and so can be synced.
     *
     * True for content entity types, except the Drupal internal types
     * (EntityGraphSource::INTERNAL_ENTITY_TYPES).
     */
    public function applies(string $entityTypeId): bool
    {
        return in_array($entityTypeId, $this->entities->entityTypeIds(), true);
    }

    /**
     * Checks whether an origin can be synced.
     *
     * An origin can be synced when the origin is an entity of a type the graph
     * has (applies()), or an origin of a source that gives the manifest of each
     * origin (OriginSourceInterface).
     */
    public function ownsOrigin(Id\NodeId $origin): bool
    {
        return null !== $this->originSource($origin);
    }

    /**
     * Gets the name of the source of an origin, such as `drupal-entities`.
     *
     * Returns null when no source has the origin.
     */
    public function sourceOf(Id\NodeId $origin): ?string
    {
        $source = $this->originSource($origin);

        return null === $source ? null : Source\AsGraphSource::nameOf($source);
    }

    /**
     * Finds the entities embedded in an entity.
     */
    public function embedded(Bridge\Entity\EntityId|ContentEntityInterface $drupalEntity): Bridge\Entity\EntityIdSet
    {
        // $found is used for recursion to prevent duplicate work.
        return Bridge\Entity\EntityIdSet::collect(function (Bridge\Entity\EntityIdSet $found) use ($drupalEntity): \Generator {
            $revisions = $this->revisions($drupalEntity);
            foreach ($revisions as $revision) {
                yield from $this->findEmbedded($revision, $found);
            }
            $id = $drupalEntity instanceof ContentEntityInterface ? Bridge\Entity\EntityId::fromEntity($drupalEntity) : $drupalEntity;
            // An embedded entity found in a revision can be the parent of an
            // embedded entity that none of these revisions reference.
            yield from $this->children([$id, ...$found->toList()], $found);
        });
    }

    /**
     * Gets the revisions to find embedded entities in.
     *
     * Gets the entity as given, or the default and latest revisions of the
     * entity with the id. Gets none when the entity does not exist.
     *
     * @return list<ContentEntityInterface>
     */
    private function revisions(Bridge\Entity\EntityId|ContentEntityInterface $drupalEntity): array
    {
        if ($drupalEntity instanceof ContentEntityInterface) {
            return [$drupalEntity];
        }

        $storage = $this->entityTypeManager->getStorage($drupalEntity->entityTypeId);
        $entity = $storage->load($drupalEntity->id);
        if (!$entity instanceof ContentEntityInterface) {
            return [];
        }
        $revisions = [$entity];
        if ($storage instanceof RevisionableStorageInterface && $entity->getEntityType()->isRevisionable()) {
            $latestRevisionId = $storage->getLatestRevisionId($drupalEntity->id);
            $latest = null !== $latestRevisionId && (string) $latestRevisionId !== (string) $entity->getRevisionId() ? $storage->loadRevision($latestRevisionId) : null;
            if ($latest instanceof ContentEntityInterface) {
                $revisions[] = $latest;
            }
        }

        return $revisions;
    }

    /**
     * Yields the entities embedded in an entity, at any depth.
     *
     * Skips an entity already in $found, and what is embedded in that entity.
     *
     * @param Bridge\Entity\EntityIdSet $found
     *   the embedded entities found so far
     *
     * @return \Generator<Bridge\Entity\EntityId>
     */
    private function findEmbedded(ContentEntityInterface $entity, Bridge\Entity\EntityIdSet $found): \Generator
    {
        foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
            foreach ($entity->getTranslation((string) $langcode)->getFields(false) as $field) {
                if (!$field instanceof EntityReferenceFieldItemListInterface) {
                    continue;
                }
                foreach ($field->referencedEntities() as $embedded) {
                    if (!$embedded instanceof ContentEntityInterface || null === $embedded->getEntityType()->get('entity_revision_parent_id_field') || !$this->applies($embedded->getEntityTypeId())) {
                        continue;
                    }
                    $id = Bridge\Entity\EntityId::fromEntity($embedded);
                    if (!$found->contains($id)) {
                        yield $id;
                        yield from $this->findEmbedded($embedded, $found);
                    }
                }
            }
        }
    }

    /**
     * Yields the embedded entities that have one of these entities as parent,
     * at any depth.
     *
     * The children of every parent of one level are found together. Each level
     * costs one query for each embedded entity type and parent entity type, so
     * the number of queries does not grow with the number of children.
     *
     * @param list<Bridge\Entity\EntityId> $parents
     * @param Bridge\Entity\EntityIdSet $found
     *   the embedded entities found so far. A child in $found is not yielded,
     *   but the children of that child are still looked up.
     *
     * @return \Generator<Bridge\Entity\EntityId>
     */
    private function children(array $parents, Bridge\Entity\EntityIdSet $found): \Generator
    {
        $types = $this->parentFields();
        $seen = Bridge\Entity\EntityIdSet::of($parents);
        for ($depth = 0; $depth < self::MAX_DEPTH && [] !== $parents && [] !== $types; ++$depth) {
            $byType = Bridge\Entity\EntityIdSet::of($parents)->byType();
            $parents = [];
            foreach ($types as $entityTypeId => [$typeField, $idField]) {
                foreach ($byType as $parentTypeId => $parentIds) {
                    foreach (array_chunk($parentIds, self::PARENTS_PER_QUERY) as $chunk) {
                        $ids = $this->entityTypeManager->getStorage($entityTypeId)->getQuery()
                            ->accessCheck(false)
                            ->condition($typeField, $parentTypeId)
                            ->condition($idField, array_map(strval(...), $chunk), 'IN')
                            ->execute();
                        foreach (is_array($ids) ? $ids : [] as $id) {
                            $child = Bridge\Entity\EntityId::of($entityTypeId, $id);
                            if ($seen->contains($child)) {
                                continue;
                            }
                            $seen->add($child);
                            $parents[] = $child;
                            if (!$found->contains($child)) {
                                yield $child;
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Gets the parent fields of each embedded entity type that the graph has.
     *
     * @return array<string, array{string, string}>
     *   the field of the parent entity type and the field of the parent id, by
     *   entity type
     */
    private function parentFields(): array
    {
        $fields = [];
        foreach ($this->entityTypeManager->getDefinitions() as $entityTypeId => $entityType) {
            $typeField = $entityType->get('entity_revision_parent_type_field');
            $idField = $entityType->get('entity_revision_parent_id_field');
            if (is_string($typeField) && is_string($idField) && $this->applies((string) $entityTypeId)) {
                $fields[(string) $entityTypeId] = [$typeField, $idField];
            }
        }

        return $fields;
    }

    /**
     * Collects the nodes and edges that the graph should contain for the entity
     * or the origin.
     *
     * Empty when the entity (or what the origin is of) does not exist, such as
     * after deletion. A plan then removes the entity from the graph.
     *
     * @throws \InvalidArgumentException
     *   when the graph has no entities of the type (applies()), or no source
     *   owns the origin (ownsOrigin())
     */
    public function manifest(Bridge\Entity\EntityId|Id\NodeId $origin): Sync\Manifest
    {
        if ($origin instanceof Bridge\Entity\EntityId) {
            return $this->entities->manifest($origin);
        }

        return ($this->originSource($origin) ?? throw new \InvalidArgumentException(sprintf('No source has the origin "%s"', $origin->value)))
            ->manifestOf($origin);
    }

    /**
     * Works out the creates, updates and deletes that would bring $graph up to
     * date with the entity or the origin.
     *
     * Nothing is written to $graph. Use sync() to apply the plan, or apply()
     * the returned plan yourself.
     *
     * @throws \InvalidArgumentException
     *   when the graph has no entities of the type (applies())
     */
    public function plan(GraphStoreInterface $graph, Bridge\Entity\EntityId|Id\NodeId $origin): Sync\Plan
    {
        $wanted = $this->manifest($origin);

        return Sync\Plan::between(
            current: Sync\Snapshot::read($graph, $wanted),
            wanted: $wanted,
            propsMerge: (($origin instanceof Id\NodeId ? $this->originSource($origin) : null) ?? $this->entities)->propsMerge(),
        );
    }

    /**
     * Updates $graph for the entity or the origin.
     *
     * Works out the plan() and applies the plan. Returns the applied plan, to
     * see what was written.
     *
     * @throws \InvalidArgumentException
     *   when the graph has no entities of the type (applies())
     */
    public function sync(GraphStoreInterface $graph, Bridge\Entity\EntityId|Id\NodeId $origin): Sync\Plan
    {
        $plan = $this->plan($graph, $origin);
        $plan->apply($graph);

        return $plan;
    }

    /**
     * Gets the source of an origin.
     *
     * For an entity, gets the entity source. Otherwise, gets the first other
     * source that owns the origin. Returns null when no source does.
     */
    private function originSource(Id\NodeId $origin): ?OriginSourceInterface
    {
        if (Bridge\Node\DrupalEntityNode::applies($origin, Props\NodeProps::of())) {
            return $this->entities->ownsOrigin($origin) ? $this->entities : null;
        }
        foreach ($this->sources as $source) {
            if ($source instanceof OriginSourceInterface && !$source instanceof Bridge\Source\EntityGraphSource && $source->ownsOrigin($origin)) {
                return $source;
            }
        }

        return null;
    }
}
