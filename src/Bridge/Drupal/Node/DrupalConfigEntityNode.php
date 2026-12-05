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
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\Display\EntityDisplayInterface;

/**
 * A Drupal config entity as a graph node.
 *
 * The id is `drupal:config:entity_type:id`, e.g: `drupal:config:webform:contact`.
 */
final class DrupalConfigEntityNode implements EntityNodeInterface, \Stringable
{
    public const PREFIX = 'drupal:config:';

    /**
     * Gets the entity, loaded on first use when the node was read back from the
     * graph.
     *
     * @throws \RuntimeException
     *   when the entity no longer exists
     */
    public ConfigEntityInterface $entity {
        get => $this->loaded ??= self::load($this->drupalEntity);
    }

    private function __construct(
        public readonly Bridge\Entity\EntityId $drupalEntity,
        private ?ConfigEntityInterface $loaded = null,
    ) {
    }

    public static function fromEntity(ConfigEntityInterface $entity): self
    {
        return new self(
            drupalEntity: Bridge\Entity\EntityId::fromEntity($entity),
            loaded: $entity,
        );
    }

    /**
     * Checks whether a node in the graph is a config entity node.
     */
    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * Makes the node of a config entity from the node id, without loading the
     * entity.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $parts = str_starts_with($id, self::PREFIX) ? explode(':', substr($id, strlen(self::PREFIX)), 2) : [];
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException(sprintf('A config entity node is %sentity_type:id, got "%s"', self::PREFIX, $id));
        }

        return new self(drupalEntity: Bridge\Entity\EntityId::of($parts[0], $parts[1]));
    }

    /**
     * Gets the node id: `drupal:config:entity_type:id`.
     */
    public function id(): Id\NodeId
    {
        return self::for($this->drupalEntity);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Makes the node id of a config entity that is not loaded.
     */
    public static function for(Bridge\Entity\EntityId $drupalEntity): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $drupalEntity);
    }

    public function props(): Bridge\Props\ConfigEntityNodeProps
    {
        $entity = $this->entity;
        $props = [
            'type' => $this->drupalEntity->entityTypeId,
            'kind' => EntityKind::Entity->value,
            'entityType' => $this->drupalEntity->entityTypeId,
            'entityId' => $this->drupalEntity->id,
            self::PRESENT => true,
        ];
        $uuid = $entity->uuid();
        if (null !== $uuid) {
            $props['uuid'] = $uuid;
        }
        $label = $this->label();
        if (null !== $label && '' !== $label) {
            $props['label'] = $label;
        }

        return Bridge\Props\ConfigEntityNodeProps::of($props);
    }

    /**
     * Gets the entity label.
     *
     * An entity display has no label, and a Layout Builder display has only the
     * bundle label. For an entity display, the label is made of the display
     * bundle, mode and context (DisplayModes::label()).
     */
    public function label(): ?string
    {
        $entity = $this->entity;
        if ($entity instanceof EntityDisplayInterface) {
            return self::displayLabel($entity);
        }
        $label = $entity->label();

        return null === $label ? null : (string) $label;
    }

    private static function displayLabel(EntityDisplayInterface $display): string
    {
        return (new Bridge\Entity\DisplayModes(\Drupal::service('entity_display.repository'), \Drupal::service('entity_type.bundle.info'), \Drupal::entityTypeManager()))->label($display);
    }

    private static function load(Bridge\Entity\EntityId $drupalEntity): ConfigEntityInterface
    {
        $entity = \Drupal::entityTypeManager()->getStorage($drupalEntity->entityTypeId)->load($drupalEntity->id);

        return $entity instanceof ConfigEntityInterface ? $entity : throw new \RuntimeException(sprintf('There is no %s config entity %s for node "%s"', $drupalEntity->entityTypeId, $drupalEntity->id, self::for($drupalEntity)->value));
    }
}
