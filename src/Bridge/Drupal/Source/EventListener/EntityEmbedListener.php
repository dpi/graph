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
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Config\Entity\ConfigEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the entities embedded in formatted text with Entity Embed.
 *
 * The HTML of a formatted text field (ReferenceMap::textFields()) embeds
 * entities with the Entity Embed `<drupal-entity>` element
 * (HtmlEmbeds::ENTITY). Each embed is an edge from the entity to the embedded
 * entity (Relation::EMBED, with the text field as `field`).
 *
 * For an embed by uuid, the entity id is looked up in one query per entity type
 * and chunk, without loading the entity (ResolvesUuidEmbeds). An embed by id
 * (`data-entity-id`) needs no lookup.
 *
 * An embedded config entity, such as a webform embedded with Entity Embed, is a
 * separate node (DrupalConfigEntityNode), since the source loads no config
 * entities. The embedded config entities are loaded once per entity type and
 * chunk, by uuid or id. Each config entity found is added as a node, with the
 * edge to that node.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the entities and forms embedded in their formatted text with Entity Embed.',
    modules: ['text', 'entity_embed'],
    extensions: ['dom'],
)]
final class EntityEmbedListener
{
    use ResolvesUuidEmbeds;

    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'entity-embed';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener(priority: 100)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->textHtml($this->references) as $text) {
            foreach (Bridge\Html\HtmlEmbeds::of($text->html, Bridge\Html\HtmlEmbeds::ENTITY) as $embed) {
                if ($this->entityTypeManager->getDefinition($embed->entityType, false) instanceof ConfigEntityTypeInterface) {
                    $event->load->defer(new Bridge\Source\Embed\ConfigEmbed(
                        from: $event->from,
                        embed: $embed,
                        field: $text->field->name,
                        langcode: $text->langcode,
                        default: $event->default,
                        latest: $event->latestIn($text->langcode),
                        past: $event->past,
                        forward: $event->forwardIn($text->langcode),
                    ));
                } elseif (null !== $embed->id) {
                    $event->addEdge(
                        to: Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of($embed->entityType, $embed->id)),
                        relation: Bridge\Source\Edge\Relation::EMBED,
                        field: $text->field->name,
                        langcode: $text->langcode,
                    );
                } elseif (null !== $embed->uuid) {
                    $event->load->defer(new Bridge\Source\Embed\UuidEmbed(
                        from: $event->from,
                        entityType: $embed->entityType,
                        uuid: $embed->uuid,
                        field: $text->field->name,
                        langcode: $text->langcode,
                        default: $event->default,
                        latest: $event->latestIn($text->langcode),
                        past: $event->past,
                        forward: $event->forwardIn($text->langcode),
                    ));
                }
            }
        }
    }

    /**
     * Adds a node for each embedded config entity, and the edge to the node.
     *
     * The config entities of each entity type are loaded in one go, by id and
     * by uuid.
     *
     * An embed that matches no config entity has no node and no edge.
     */
    #[AsEventListener(priority: 100)]
    public function resolveConfigEmbeds(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        $byType = [];
        foreach ($event->load->takeDeferred(Bridge\Source\Embed\ConfigEmbed::class) as $embed) {
            $byType[$embed->embed->entityType][] = $embed;
        }

        foreach ($byType as $entityTypeId => $embeds) {
            $storage = $this->entityTypeManager->getStorage($entityTypeId);
            $ids = array_map(static fn (Bridge\Source\Embed\ConfigEmbed $embed): ?string => $embed->embed->id, $embeds)
                |> (static fn (array $ids): array => array_filter($ids, is_string(...)))
                |> array_unique(...)
                |> array_values(...);
            $uuids = array_map(static fn (Bridge\Source\Embed\ConfigEmbed $embed): ?string => $embed->embed->uuid, $embeds)
                |> (static fn (array $uuids): array => array_filter($uuids, is_string(...)))
                |> array_unique(...)
                |> array_values(...);

            $byId = [];
            $byUuid = [];
            $entities = [...([] === $ids ? [] : $storage->loadMultiple($ids)), ...([] === $uuids ? [] : $storage->loadByProperties(['uuid' => $uuids]))];
            foreach ($entities as $entity) {
                if ($entity instanceof ConfigEntityInterface) {
                    $byId[(string) $entity->id()] = $entity;
                    if (null !== $entity->uuid()) {
                        $byUuid[$entity->uuid()] = $entity;
                    }
                }
            }

            foreach ($embeds as $embed) {
                $entity = null !== $embed->embed->uuid ? $byUuid[$embed->embed->uuid] ?? null : $byId[(string) $embed->embed->id] ?? null;
                if (null !== $entity) {
                    $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($entity);
                    $event->load->addNode(node: $node, props: $node->props(), origin: $embed->from);
                    $event->load->addEdge(edge: $embed->edge((string) $entity->id()));
                }
            }
        }
    }
}
