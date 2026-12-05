<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Entity\ContentEntityInterface;

/**
 * A Drupal content entity as a graph node.
 *
 * The id is `drupal:entity:entity_type:id`, such as `drupal:entity:node:12`.
 */
final class DrupalEntityNode implements EntityNodeInterface, \Stringable
{
    public const PREFIX = 'drupal:entity:';

    /**
     * Gets the entity, loaded on first use when the node was read back from the graph.
     *
     * @throws \RuntimeException
     *   when the entity no longer exists
     */
    public ContentEntityInterface $entity {
        get => $this->loaded ??= self::load($this->drupalEntity);
    }

    private function __construct(
        public readonly Bridge\Entity\EntityId $drupalEntity,
        private ?ContentEntityInterface $loaded = null,
    ) {
    }

    public static function fromEntity(ContentEntityInterface $entity): self
    {
        return new self(
            drupalEntity: Bridge\Entity\EntityId::fromEntity($entity),
            loaded: $entity,
        );
    }

    /**
     * Checks whether a node in the graph is an entity node.
     */
    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * Makes the node of an entity from the node id, without loading the entity.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        return new self(drupalEntity: self::parse($nodeId));
    }

    /**
     * Gets the node id: `drupal:entity:entity_type:id`.
     */
    public function id(): Id\NodeId
    {
        return self::for($this->drupalEntity);
    }

    public function kind(): EntityKind
    {
        return match (true) {
            'paragraph' === $this->entity->getEntityTypeId(),
            $this->entity instanceof BlockContentInterface && !$this->entity->isReusable() => EntityKind::Embedded,
            default => EntityKind::Entity,
        };
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Makes the node id of an entity that is not loaded, such as a reference
     * target.
     */
    public static function for(Bridge\Entity\EntityId $drupalEntity): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $drupalEntity);
    }

    /**
     * Gets the entity node properties that a node id gives
     * (EntityNodeProps::forEntityId()).
     *
     * A source that leads to an entity without loading the entity gives the
     * entity node these properties.
     *
     * @throws \InvalidArgumentException
     *   when the node id is not an entity node id
     */
    public static function idProps(Id\NodeId $id): Bridge\Props\EntityNodeProps
    {
        return Bridge\Props\EntityNodeProps::forEntityId(self::parse($id));
    }

    /**
     * Gets the entity of a node id.
     */
    public static function parse(Id\NodeId $id): Bridge\Entity\EntityId
    {
        $nodeId = $id->value;
        $parts = str_starts_with($nodeId, self::PREFIX) ? explode(':', substr($nodeId, strlen(self::PREFIX)), 2) : [];
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException(sprintf('A node is %sentity_type:id, got "%s"', self::PREFIX, $nodeId));
        }

        return Bridge\Entity\EntityId::of($parts[0], $parts[1]);
    }

    private static function load(Bridge\Entity\EntityId $drupalEntity): ContentEntityInterface
    {
        $entity = \Drupal::entityTypeManager()->getStorage($drupalEntity->entityTypeId)->load($drupalEntity->id);

        return $entity instanceof ContentEntityInterface ? $entity : throw new \RuntimeException(sprintf('There is no %s entity %s for node "%s"', $drupalEntity->entityTypeId, $drupalEntity->id, self::for($drupalEntity)->value));
    }

    /**
     * Converts a langcode for use in a property name.
     *
     * Property names allow only letters, digits and underscores, so `zh-hans`
     * becomes `zh_hans`.
     */
    public static function langKey(string $langcode): string
    {
        return str_replace('-', '_', $langcode) |> strtolower(...);
    }
}
