<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\Core\Cache\MemoryCache\MemoryCacheInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The Drupal content entities as a graph.
 *
 * - There is one node per entity (`drupal:entity:entity_type:id`, via DrupalEntityNode).
 * - Event listeners find the edges and other nodes in each entity.
 *
 * Each entity type is loaded in chunks of ids, in id order. The storage cache
 * is cleared after each chunk to keep memory usage low.
 *
 * One Manifest is found per origin. nodes() and edges() combine the
 * manifests (FromManifests). Edges wait until every manifest is read, since an
 * edge may only point at a node that exists, and a target can come later than
 * the entity that references the target. manifest() collects one entity as a
 * chunk of one (EntityGraphSync).
 */
#[Source\AsGraphSource(
    name: 'drupal-entities',
    label: 'Content entities',
    description: 'Every content entity of every type, not only nodes: media, users, taxonomy terms, files, block content and the rest, the references between them, and their URLs.',
)]
final class EntityGraphSource implements Bridge\Sync\OriginSourceInterface, Source\Facet\FacetProviderInterface, Source\StepSourceInterface
{
    use Sync\FromManifests;

    /**
     * @var positive-int
     *
     * @internal
     */
    public const DEFAULT_CHUNK = 200;

    /**
     * The number of chunks between cycle collections while loading.
     *
     * The automatic cycle collector is disabled while loading, and the cycles
     * are collected after every few chunks instead.
     *
     * @var positive-int
     *
     * @internal
     */
    public const COLLECT_EVERY = 3;

    /**
     * The base field of a file entity whose value is the file uri.
     *
     * The edge to the file on disk uses this as the `field`.
     *
     * @internal
     */
    public const FILE_URI_FIELD = 'uri';

    /**
     * @var list<string>
     *
     * @internal
     */
    public const INTERNAL_ENTITY_TYPES = ['content_moderation_state', 'path_alias'];

    /**
     * The users that Drupal reserves: the anonymous user (0) and the super user (1).
     *
     * These are system accounts rather than accounts of regular people.
     *
     * @internal
     *
     * @var list<int>
     */
    public const RESERVED_USER_IDS = [0, 1];

    /**
     * Whether the reserved users are skipped.
     *
     * Skipped reserved users have no node, and the edges to reserved users have
     * no node either. For example, the author edge of every entity.
     */
    private bool $omitReservedUsers = true;

    /**
     * @var list<string>|null
     *   null for every content entity type except the internal ones
     */
    private ?array $entityTypeIds = null;

    /**
     * @var positive-int
     */
    private int $chunk = self::DEFAULT_CHUNK;

    /**
     * @var array<string, int>
     *   the number of entities loaded, by entity type
     */
    private array $counts = [];

    /**
     * @var (\Closure(int<0, max>): void)|null
     *   called with the number of entities in each chunk loaded
     */
    private ?\Closure $step = null;

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly LanguageManagerInterface $languageManager,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly Bridge\Entity\EntityIds $ids,
        private readonly Source\FileSystem\FileSystems $fileSystems,
        private readonly EntityTypeBundleInfoInterface $bundleInfo,
        private readonly ?MemoryCacheInterface $entityMemoryCache = null,
    ) {
    }

    /**
     * Makes a copy that loads only these entity types.
     *
     * @param list<string>|null $entityTypeIds
     *   null for every content entity type
     */
    #[\NoDiscard]
    public function withEntityTypes(?array $entityTypeIds): self
    {
        if (null !== $entityTypeIds) {
            $unknown = array_diff($entityTypeIds, $this->contentEntityTypeIds());
            if ([] !== $unknown) {
                throw new \InvalidArgumentException(sprintf('Not content entity types: %s. Use some of [%s].', implode(', ', $unknown), implode(', ', $this->contentEntityTypeIds())));
            }
        }

        // New instance, keep values but reset caches.
        return clone($this, ['entityTypeIds' => $entityTypeIds, 'combined' => null, 'counts' => []]);
    }

    /**
     * Makes a copy that loads this many entities at a time.
     *
     * @param positive-int $chunk
     */
    #[\NoDiscard]
    public function withChunkSize(int $chunk): self
    {
        if ($chunk < 1) {
            throw new \InvalidArgumentException('The chunk size must be at least 1');
        }

        // New instance, keep values but reset caches.
        return clone($this, ['chunk' => $chunk, 'combined' => null, 'counts' => []]);
    }

    /**
     * Gets the facets of the nodes this source adds.
     *
     * The facets are:
     *
     * - the embedded nodes, of every type
     * - the locators: URLs, links as written, and the front page
     * - the entity types the source loads, with the bundles
     * - the files on disk that file entities lead to
     * - the nodes other than entities that the listeners add
     *   (CollectFacetsEvent), with each listener on the current dispatcher
     */
    public function facets(): Source\Facet\Facets
    {
        $event = $this->eventDispatcher->dispatch(new Event\CollectFacetsEvent());

        return Source\Facet\Facets::of(
            Bridge\Facet\DrupalFacets::embedded(),
            Bridge\Facet\DrupalFacets::locators(),
            Bridge\Facet\DrupalFacets::entityTypes($this->entityTypeManager, $this->bundleInfo, $this->entityTypeIds()),
            Bridge\Facet\DrupalFacets::files($this->fileSystems),
            $event->facets(),
        );
    }

    /**
     * @return list<string>
     *   the entity types this source loads
     */
    public function entityTypeIds(): array
    {
        return $this->entityTypeIds ?? $this->contentEntityTypeIds();
    }

    /**
     * @return array<string, int>
     *   the number of entities loaded by the last manifests() (or nodes()), by
     *   entity type
     */
    public function counts(): array
    {
        return $this->counts;
    }

    public function nodeCount(): int
    {
        return $this->countIds(omit: true);
    }

    public function stepUnit(): string
    {
        return 'entities';
    }

    /**
     * Counts the entity ids, the omitted ones included, as each chunk has them.
     */
    public function stepCount(): int
    {
        return $this->countIds(omit: false);
    }

    #[\NoDiscard]
    public function withStep(?\Closure $step): static
    {
        return clone($this, ['step' => $step]);
    }

    /**
     * Counts the ids of the entity types this source loads.
     *
     * @return int<0, max>
     */
    private function countIds(bool $omit): int
    {
        $count = 0;
        foreach ($this->entityTypeIds() as $entityTypeId) {
            $query = $this->ids->query($entityTypeId);
            $omitted = $omit ? $this->omitted($entityTypeId) : [];
            if ([] !== $omitted) {
                $query->condition($this->ids->key($entityTypeId, 'id'), $omitted, 'NOT IN');
            }
            $count += max(0, (int) $query->count()->execute());
        }

        return $count;
    }

    public function propsMerge(): Sync\PropsMergeInterface
    {
        // Merges the edges of several origins between the same nodes, as the
        // references of one origin are merged.
        return new Edge\EdgeMerge();
    }

    /**
     * Gets the manifests of each entity type, then of each chunk.
     *
     * There is a manifest per entity, and one for each node found whatever the
     * entities are. For example, the config entity of a bundle, or the front
     * page.
     *
     * @return \Generator<Sync\Manifest>
     */
    public function manifests(): \Generator
    {
        $load = new Load\EntityGraphLoad($this->languages(), $this->omitted(...));
        $this->counts = [];

        $gc = gc_enabled();
        if ($gc) {
            gc_disable();
        }
        $chunks = 0;
        try {
            foreach ($this->entityTypeIds() as $entityTypeId) {
                $storage = $this->entityTypeManager->getStorage($entityTypeId);
                $this->counts[$entityTypeId] = 0;

                $this->eventDispatcher->dispatch(new Event\EntityTypeLoadingEvent($load, $entityTypeId));
                yield from $this->takeManifests($load);

                foreach ($this->ids->chunks(entityTypeId: $entityTypeId, size: $this->chunk) as $chunk) {
                    $this->counts[$entityTypeId] += $this->collect($load, $storage, $chunk);
                    $this->step?->__invoke(count($chunk));
                    yield from $this->takeManifests($load);
                    $this->forget($storage, $chunk);
                    if ($gc && 0 === ++$chunks % self::COLLECT_EVERY) {
                        gc_collect_cycles();
                    }
                }
            }
        } finally {
            if ($gc) {
                gc_enable();
            }
        }
    }

    /**
     * Collects what the graph must have of one entity.
     *
     * The manifest contains the entity node, the other nodes the entity leads
     * to and the entity edges, from the default revision and the forward
     * revision. The entity is collected as manifests() collects a chunk. The
     * manifest skips what is found once for every entity, such as the bundle
     * node and the front page, though the entity edges may lead to those nodes.
     *
     * The entity is loaded again, and not added to the storage cache. An entity
     * that does not exist (deleted), or is skipped (a reserved user), has an
     * empty manifest. The graph should then have nothing of the entity.
     *
     * @throws \InvalidArgumentException
     *   when the entity type is not one this source loads
     */
    public function manifest(Bridge\Entity\EntityId $drupalEntity): Sync\Manifest
    {
        if (!in_array($drupalEntity->entityTypeId, $this->contentEntityTypeIds(), true)) {
            throw new \InvalidArgumentException(sprintf('Not a content entity type the graph has: %s', $drupalEntity->entityTypeId));
        }
        $id = $this->ids->id($drupalEntity->entityTypeId, $drupalEntity->id);
        $nodeId = Bridge\Node\DrupalEntityNode::for($drupalEntity);
        $storage = $this->entityTypeManager->getStorage($drupalEntity->entityTypeId);
        $load = new Load\EntityGraphLoad($this->languages(), $this->omitted(...));

        // as a chunk of one, loaded again, and not cached for the next load of
        // the entity
        $storage->resetCache([$id]);
        $this->collect($load, $storage, [$id]);
        $storage->resetCache([$id]);

        return $this->takeManifests($load)->get($nodeId) ?? new Sync\Manifest($nodeId);
    }

    /**
     * Checks whether an origin is an entity of an entity type this source loads.
     */
    public function ownsOrigin(Id\NodeId $origin): bool
    {
        return Bridge\Node\DrupalEntityNode::applies($origin, Props\NodeProps::of()) && in_array(Bridge\Node\DrupalEntityNode::parse($origin)->entityTypeId, $this->entityTypeIds(), true);
    }

    /**
     * Collects the manifest of an entity (manifest()) by the entity node id.
     *
     * @throws \InvalidArgumentException
     *   when the origin is not an entity of an entity type this source loads
     */
    public function manifestOf(Id\NodeId $origin): Sync\Manifest
    {
        if (!$this->ownsOrigin($origin)) {
            throw new \InvalidArgumentException(sprintf('Not an entity of an entity type the graph has: %s', $origin->value));
        }

        return $this->manifest(Bridge\Node\DrupalEntityNode::parse($origin));
    }

    /**
     * Takes the manifests collected so far (EntityGraphLoad::takeManifests()),
     * with the file details that the source adds.
     *
     * The source adds the `bundle` of each file node, and the edge from a file
     * entity to the file on disk.
     *
     * @return Id\IdMap<Id\NodeId, Sync\Manifest>
     *   keyed by origin
     */
    private function takeManifests(Load\EntityGraphLoad $load): Id\IdMap
    {
        $manifests = $load->takeManifests();
        foreach ($manifests as $manifest) {
            $this->addFiles($manifest);
        }

        return $manifests;
    }

    /**
     * Adds the file node and an edge to the file, for a file entity whose file
     * is on disk.
     */
    private function addFiles(Sync\Manifest $manifest): void
    {
        $entity = $manifest->node($manifest->origin);
        $uri = 'file' === $entity?->get('entityType') ? $entity->get(self::FILE_URI_FIELD) : null;
        $file = is_string($uri) ? $this->fileSystems->file($uri) : null;
        if (null !== $file) {
            $manifest->addNode($file->node, $file->props);
            $manifest->addEdge($manifest->origin, $file->node->id(), Edge\References::edge(Edge\Relation::FILE, self::FILE_URI_FIELD, Edge\EdgeSet::LANGCODE_ALL));
        }
    }

    /**
     * Collects a chunk of entities of one type into $load.
     *
     * The chunk collects the default revision of each entity, then the forward
     * revisions among those, then what was deferred to the end of the chunk.
     *
     * Returns the number of entities, without those skipped.
     *
     * @param list<int|string> $ids
     */
    private function collect(Load\EntityGraphLoad $load, EntityStorageInterface $storage, array $ids): int
    {
        $entityType = $storage->getEntityType();
        $entityTypeId = $entityType->id();
        $omitted = $this->omitted($entityTypeId);
        if ([] !== $omitted) {
            $ids = array_filter($ids, static fn (int|string $id): bool => !in_array($id, $omitted, true))
                |> array_values(...);
            if ([] === $ids) {
                return 0;
            }
        }
        $revisionable = $storage instanceof RevisionableStorageInterface && $entityType->isRevisionable();
        $latest = $revisionable ? $this->ids->latestRevisionIds($entityTypeId, $ids) : [];

        $count = 0;
        $forward = [];
        foreach (self::load($storage, $ids) as $node) {
            $entity = $node->entity;
            $latestRevisionId = $latest[$this->ids->id($entityTypeId, $entity)] ?? null;
            $hasForward = null !== $latestRevisionId && $latestRevisionId !== $this->ids->revisionId($entityTypeId, $entity);
            if ($hasForward) {
                $forward[] = $latestRevisionId;
            }

            $load->addEntity(node: $node, props: $this->props(node: $node, hasForward: $hasForward));
            $this->eventDispatcher->dispatch(new Event\CollectRevisionEvent($load, $entity, $node->id(), true, !$hasForward));
            ++$count;
        }

        if ([] !== $forward && $storage instanceof RevisionableStorageInterface) {
            foreach ($storage->loadMultipleRevisions($forward) as $revision) {
                if ($revision instanceof ContentEntityInterface) {
                    $this->eventDispatcher->dispatch(new Event\CollectRevisionEvent($load, $revision, Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::fromEntity($revision)), false, true));
                }
            }
        }

        $this->eventDispatcher->dispatch(new Event\ChunkCollectedEvent($load, $entityTypeId));

        return $count;
    }

    /**
     * Deletes a chunk of entities from the entity memory cache.
     *
     * EntityStorageInterface::resetCache() with ids also deletes the entities
     * from the persistent entity cache, and invalidates the revision cache tags
     * of the entities. That is a write per entity, and leaves the entity cache
     * empty after a load. Without the entity memory cache, resetCache() runs.
     *
     * @param list<int|string> $ids
     */
    private function forget(EntityStorageInterface $storage, array $ids): void
    {
        if (null === $this->entityMemoryCache) {
            $storage->resetCache($ids);

            return;
        }
        $entityTypeId = $storage->getEntityTypeId();
        // The same cache ids as EntityStorageBase::buildCacheId().
        $cids = array_map(static fn (int|string $id): string => "values:{$entityTypeId}:{$id}", $ids);
        $this->entityMemoryCache->deleteMultiple($cids);
    }

    /**
     * @return list<int|string>
     *   the ids of an entity type that are skipped
     */
    private function omitted(string $entityTypeId): array
    {
        return 'user' === $entityTypeId && $this->omitReservedUsers ? self::RESERVED_USER_IDS : [];
    }

    /**
     * @return list<string>
     *   every content entity type, excluding internal,those without ids.
     *   Entity types without ids have no entities to load, such as the
     *   Entity Embed placeholder for an entity that Entity Embed cannot load.
     */
    private function contentEntityTypeIds(): array
    {
        $ids = [];
        foreach ($this->entityTypeManager->getDefinitions() as $id => $definition) {
            if ($definition instanceof ContentEntityTypeInterface && $this->ids->hasKey((string) $id, 'id') && !in_array($id, self::INTERNAL_ENTITY_TYPES, true)) {
                $ids[] = (string) $id;
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * @return list<string>
     *   the site languages, as found at the start of each load. An edge in each
     *   of these languages is in every language.
     */
    private function languages(): array
    {
        return array_map(strval(...), array_keys($this->languageManager->getLanguages()));
    }

    /**
     * @param list<int|string> $ids
     *
     * @return \Generator<Bridge\Node\DrupalEntityNode>
     *   the content entities among these ids
     */
    private static function load(EntityStorageInterface $storage, array $ids): \Generator
    {
        foreach ($storage->loadMultiple($ids) as $entity) {
            if ($entity instanceof ContentEntityInterface) {
                yield Bridge\Node\DrupalEntityNode::fromEntity($entity);
            }
        }
    }

    /**
     * Gets the properties that every entity node has.
     *
     * The listeners to CollectEntityPropsEvent add the other properties.
     */
    private function props(Bridge\Node\DrupalEntityNode $node, bool $hasForward): Bridge\Props\EntityNodeProps
    {
        $entity = $node->entity;
        $props = [
            'type' => $entity->getEntityTypeId(),
            'kind' => $node->kind()->value,
            'entityType' => $entity->getEntityTypeId(),
            'bundle' => $entity->bundle(),
            'entityId' => (string) $entity->id(),
            // Because we're loading everything from the DB we know it exists.
            Bridge\Node\DrupalEntityNode::PRESENT => true,
        ];
        if ($entity->getEntityType()->isRevisionable()) {
            $props['hasForward'] = $hasForward;
        }

        return Bridge\Props\EntityNodeProps::of(
            $this->eventDispatcher->dispatch(
                event: new Event\CollectEntityPropsEvent($node, $props),
            )->props(),
        );
    }
}
