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
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Support;

/**
 * A missing entity, named by uuid, as a graph node.
 *
 * An embed in text (`<drupal-media data-entity-uuid>`) leads to this node when
 * no entity has the uuid. The id is `drupal:missing-entity:entity_type:uuid`.
 */
final readonly class MissingEntityNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:missing-entity:';

    public function __construct(
        public string $entityTypeId,
        public string $uuid,
    ) {
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        return str_starts_with($nodeId->value, self::PREFIX);
    }

    /**
     * @throws \InvalidArgumentException
     *   when the stored node is not a missing entity node
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $parts = self::applies($nodeId, $props) ? explode(':', substr($nodeId->value, strlen(self::PREFIX)), 2) : [];
        if (2 !== count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException(sprintf('A missing entity node is %sentity_type:uuid, got "%s"', self::PREFIX, $nodeId->value));
        }

        return new self(
            entityTypeId: $parts[0],
            uuid: Support\Value::string($props['uuid'] ?? null) ?: $parts[1],
        );
    }

    /**
     * Makes the node id of a missing entity from the entity type and uuid.
     */
    public static function for(string $entityTypeId, string $uuid): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $entityTypeId . ':' . $uuid);
    }

    public function id(): Id\NodeId
    {
        return self::for($this->entityTypeId, $this->uuid);
    }

    public function props(): Bridge\Props\DrupalNodeProps
    {
        return Bridge\Props\DrupalNodeProps::of([
            'type' => $this->entityTypeId,
            'kind' => EntityKind::Entity->value,
            'entityType' => $this->entityTypeId,
            'uuid' => $this->uuid,
        ]);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }
}
