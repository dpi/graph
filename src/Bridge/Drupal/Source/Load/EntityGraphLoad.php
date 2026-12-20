<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Load;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Sync;

/**
 * Collects what one run of EntityGraphSource found since takeManifests().
 *
 * The findings are kept by origin. The origin is the node that each node and
 * edge is derived from. That is the entity that led to the node or edge. For a
 * node found whatever the entities are, such as the config entity of a bundle,
 * the origin is the node itself. What the collectors deferred to the end of the
 * chunk is also kept. takeManifests() returns the findings as a
 * Manifest per origin.
 *
 * The events of a run contain the load, so the listeners that collect from
 * events keep no state.
 */
final class EntityGraphLoad
{
    /**
     * @var Id\IdMap<Id\NodeId, Node\NodeWithProps<Bridge\Node\DrupalEntityNode>>
     *   the entities collected
     */
    private Id\IdMap $entities;

    /**
     * @var Id\IdMap<Id\NodeId, Id\IdMap<Id\NodeId, Node\NodeWithProps>>
     *   the nodes other than entities, by origin
     */
    private Id\IdMap $nodes;

    /**
     * @var Id\IdMap<Id\NodeId, Id\IdMap<Id\NodeId, Node\NodeWithProps<Bridge\Node\DrupalEntityNode>>>
     *   the named entities that do not exist, by origin
     */
    private Id\IdMap $named;

    /**
     * @var Id\IdMap<Id\NodeId, Bridge\Source\Edge\EdgeSet>
     *   the edges, by origin
     */
    private Id\IdMap $edges;

    /**
     * @var Id\IdSet<Id\NodeId>
     *   every node added in the run
     */
    private Id\IdSet $added;

    /**
     * @var array<T of class-string, list<new<T>>>
     *   what the collectors deferred, keyed by class
     */
    private array $deferred = [];

    /**
     * @var Id\IdMap<Id\NodeId, Id\NodeId>
     *   the owner of each entity that is collected with an owner (own())
     */
    private Id\IdMap $owners;

    /**
     * @param list<string> $languages
     *   the site languages. An edge in all the site languages is in every
     *   language.
     * @param (\Closure(string): list<int|string>)|null $omitted
     *   gets the ids of an entity type that the source skips on purpose, such
     *   as a reserved user. A missing skipped entity is not a broken reference.
     */
    public function __construct(
        public readonly array $languages,
        private readonly ?\Closure $omitted = null,
    ) {
        $this->added = new Id\IdSet();
        $this->forget();
        $this->disown();
    }

    /**
     * Makes another node the origin of what an entity leads to.
     *
     * Until disown(), a node or an edge added with the entity as origin has
     * the owner as origin. For example, an inline block is collected with the
     * entity whose layout contains the block, so the references of the block
     * are derived from that entity.
     */
    public function own(Id\NodeId $entity, Id\NodeId $owner): void
    {
        $this->owners[$entity] = $owner;
    }

    /**
     * Forgets every owner (own()).
     */
    public function disown(): void
    {
        /** @var Id\IdMap<Id\NodeId, Id\NodeId> $owners */
        $owners = new Id\IdMap();
        $this->owners = $owners;
    }

    /**
     * Adds the node of an entity, as the first node of the entity manifest.
     */
    public function addEntity(Bridge\Node\DrupalEntityNode $node, Props\NodePropsInterface $props): void
    {
        $this->entities[$node->id()] = new Node\NodeWithProps($node, $props);
        $this->added->add($node->id());
    }

    /**
     * Adds a node that is not an entity.
     *
     * The first props added for a node by an origin are kept.
     *
     * @param Id\NodeId|null $origin
     *   the node that this node is derived from, such as the entity that led to
     *   this node. Null when the node is the origin.
     */
    public function addNode(Node\NodeInterface $node, Props\NodePropsInterface $props, ?Id\NodeId $origin = null): void
    {
        $id = $node->id();
        $origin = null === $origin ? $id : $this->owners->get($origin) ?? $origin;
        if (!isset($this->nodes[$origin])) {
            /** @var Id\IdMap<Id\NodeId, Node\NodeWithProps> $nodes */
            $nodes = new Id\IdMap();
            $this->nodes[$origin] = $nodes;
        }
        $this->nodes[$origin][$id] ??= new Node\NodeWithProps($node, $props);
        $this->added->add($id);
    }

    /**
     * Adds the node of an entity that something names but that does not exist
     * (DrupalEntityNode::idProps()).
     *
     * The node never has `present`.
     *
     * @param Id\NodeId $origin
     *   the node that this node is derived from: the entity that names the
     *   missing entity
     */
    public function addNamedEntity(Bridge\Entity\EntityId $entity, Id\NodeId $origin): void
    {
        $id = Bridge\Node\DrupalEntityNode::for($entity);
        $origin = $this->owners->get($origin) ?? $origin;
        if (!isset($this->named[$origin])) {
            /** @var Id\IdMap<Id\NodeId, Node\NodeWithProps<Bridge\Node\DrupalEntityNode>> $nodes */
            $nodes = new Id\IdMap();
            $this->named[$origin] = $nodes;
        }
        $this->named[$origin][$id] ??= new Node\NodeWithProps(Bridge\Node\DrupalEntityNode::fromStored($id, Bridge\Node\DrupalEntityNode::idProps($id)), Bridge\Node\DrupalEntityNode::idProps($id));
        $this->added->add($id);
    }

    /**
     * Adds an edge, derived from the edge origin
     * (DrupalEntityReferenceEdge::origin()).
     */
    public function addEdge(Bridge\Source\Edge\DrupalEntityReferenceEdge $edge): void
    {
        $origin = $this->owners->get($edge->origin()) ?? $edge->origin();
        $this->edges[$origin] ??= new Bridge\Source\Edge\EdgeSet($this->languages);
        $this->edges[$origin][] = $edge;
    }

    /**
     * Takes what was found since the last call, as a manifest per origin.
     *
     * The manifests returned are forgotten. The manifests of entities come
     * first, in the order the entities were added, each starting with the
     * entity node. The manifests of the other origins follow.
     *
     * @return Id\IdMap<Id\NodeId, Sync\Manifest>
     *   keyed by origin
     */
    public function takeManifests(): Id\IdMap
    {
        /** @var Id\IdMap<Id\NodeId, Sync\Manifest> $manifests */
        $manifests = new Id\IdMap();
        foreach ($this->entities as $id => $entity) {
            $manifests[$id] = new Sync\Manifest($id);
            $manifests[$id]->addNode($entity->node, $entity->props);
        }
        foreach ($this->nodes as $origin => $nodes) {
            $manifest = $manifests->get($origin) ?? $manifests[$origin] = new Sync\Manifest($origin);
            foreach ($nodes as $node) {
                $manifest->addNode($node->node, $node->props);
            }
        }
        foreach ($this->named as $origin => $nodes) {
            $manifest = $manifests->get($origin) ?? $manifests[$origin] = new Sync\Manifest($origin);
            foreach ($nodes as $named) {
                $manifest->addNode($named->node, $named->props);
            }
        }
        foreach ($this->edges as $origin => $edges) {
            $manifest = $manifests->get($origin) ?? $manifests[$origin] = new Sync\Manifest($origin);
            foreach ($edges->edges() as $edge => $props) {
                $manifest->addEdge($edge->from->id(), $edge->to->id(), $props);
            }
        }
        $this->forget();

        return $manifests;
    }

    /**
     * Checks whether a node was added in this run, by any origin.
     */
    public function has(Id\NodeId $id): bool
    {
        return $this->added->has($id);
    }

    /**
     * Checks whether the source skips an entity on purpose, such as a reserved
     * user.
     *
     * The graph has no node of a skipped entity, though the entity may exist.
     */
    public function omits(Bridge\Entity\EntityId $entity): bool
    {
        return null !== $this->omitted && in_array((string) $entity->id, array_map(strval(...), ($this->omitted)($entity->entityTypeId)), true);
    }

    /**
     * Gets every reference added since the last takeManifests(), which are the
     * references of the chunk.
     *
     * @return \Generator<int, Bridge\Source\Edge\DrupalEntityReferenceEdge>
     */
    public function references(): \Generator
    {
        foreach ($this->edges as $edges) {
            yield from $edges->added();
        }
    }

    /**
     * Keeps an item to look up once for the whole chunk, such as an id by uuid.
     *
     * takeDeferred() returns the item.
     */
    public function defer(object $item): void
    {
        $this->deferred[$item::class][] = $item;
    }

    /**
     * Gets the deferred items of a class that are still to be taken
     * (takeDeferred()).
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function deferred(string $class): array
    {
        return $this->deferred[$class] ?? [];
    }

    /**
     * Takes the deferred items of a class since the last call.
     *
     * The items returned are forgotten.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function takeDeferred(string $class): array
    {
        $items = $this->deferred[$class] ?? [];
        unset($this->deferred[$class]);

        return $items;
    }

    private function forget(): void
    {
        $this->entities = new Id\IdMap();
        $this->nodes = new Id\IdMap();
        $this->named = new Id\IdMap();
        $this->edges = new Id\IdMap();
    }
}
