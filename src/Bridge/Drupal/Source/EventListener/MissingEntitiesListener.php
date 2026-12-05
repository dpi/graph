<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Keeps broken references as edges to nodes of the missing entities.
 *
 * An entity may reference or embed an entity that does not exist. The edge is
 * kept, to a node of the missing entity, so the graph can be asked for the
 * broken references (`present` not true).
 *
 * Without the feature, an edge to an entity that does not exist has no node to
 * lead to, and is skipped.
 *
 * Once a chunk is collected, the entities that the chunk edges lead to are
 * looked up, one query per entity type. An entity named by id that does not
 * exist uses the entity node without `present` (DrupalEntityNode::idProps()).
 * That is the node a reference would lead to if the entity existed. An embed by
 * uuid that matches no entity (UuidEmbed) leads to the missing entity node
 * (MissingEntityNode), with the embed relation and field. Each node is derived
 * from the entity that names the missing entity. A sync of that entity then
 * keeps the node while the reference exists. An entity that the source skips on
 * purpose, such as a reserved user (EntityGraphLoad::omits()), is not a broken
 * reference, and has no node.
 */
#[AsEntityGraphListener(
    description: 'Keeps references and embeds of entities that no longer exist, such as a deleted media item a page still embeds, as broken references the graph can list.',
)]
final class MissingEntitiesListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'missing-entities';

    public function __construct(
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    /**
     * Adds an edge to the missing entity node for each embed by uuid that
     * matches no entity.
     *
     * The edges are added before the embed listeners take the embeds
     * (ResolvesUuidEmbeds), since the embed listeners add no edge for such an
     * embed.
     */
    #[AsEventListener(priority: 150)]
    public function embedsOfNoEntity(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        $byType = [];
        foreach ($event->load->deferred(Bridge\Source\Embed\UuidEmbed::class) as $embed) {
            $byType[$embed->entityType][] = $embed;
        }
        foreach ($byType as $entityTypeId => $embeds) {
            if (!$this->ids->isContent($entityTypeId)) {
                continue;
            }
            $ids = $this->ids->byUuid($entityTypeId, array_map(static fn (Bridge\Source\Embed\UuidEmbed $embed): string => $embed->uuid, $embeds));
            foreach ($embeds as $embed) {
                if (!isset($ids[$embed->uuid])) {
                    $node = new Bridge\Node\MissingEntityNode($entityTypeId, $embed->uuid);
                    $event->load->addNode(node: $node, props: $node->props(), origin: $embed->from);
                    $event->load->addEdge(edge: $embed->edgeTo($node->id()));
                }
            }
        }
    }

    /**
     * Adds a node for each entity that the chunk edges lead to by id, when the
     * entity does not exist.
     *
     * Runs once the embeds are resolved.
     */
    #[AsEventListener(priority: 50)]
    public function referencesToNoEntity(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        /** @var array<string, list<Bridge\Source\Edge\DrupalEntityReferenceEdge>> $byType */
        $byType = [];
        foreach ($event->load->references() as $reference) {
            if (!str_starts_with($reference->to->value, Bridge\Node\DrupalEntityNode::PREFIX)) {
                continue;
            }
            $entity = Bridge\Node\DrupalEntityNode::parse($reference->to);
            if (!$event->load->omits($entity)) {
                $byType[$entity->entityTypeId][] = $reference;
            }
        }
        foreach ($byType as $entityTypeId => $references) {
            if (!$this->ids->isContent($entityTypeId)) {
                continue;
            }
            $named = array_map(static fn (Bridge\Source\Edge\DrupalEntityReferenceEdge $reference): string => Bridge\Node\DrupalEntityNode::parse($reference->to)->id, $references);
            $existing = array_flip(array_map(strval(...), $this->ids->existing($entityTypeId, array_values(array_unique($named, \SORT_STRING)))));
            foreach ($references as $reference) {
                $entity = Bridge\Node\DrupalEntityNode::parse($reference->to);
                if (!isset($existing[(string) $entity->id])) {
                    $event->load->addNamedEntity(Bridge\Entity\EntityId::of($entityTypeId, $entity->id), $reference->origin());
                }
            }
        }
    }
}
