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

/**
 * A display mode of an entity type as a graph node.
 *
 * The id is `drupal:display-mode:context:entity_type:mode`, such as
 * `drupal:display-mode:view:node:teaser`. The mode is a view mode or a form
 * mode from the Drupal registry of modes (DisplayModes). This includes
 * `default`, which is not a config entity.
 */
final class DisplayModeNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:display-mode:';

    /**
     * The `type` of a display mode node, where an entity node has the entity
     * type.
     */
    public const NODE_TYPE = 'display_mode';

    private function __construct(
        public readonly Bridge\Entity\DisplayContext $context,
        public readonly string $targetEntityTypeId,
        public readonly string $mode,
        private readonly ?string $label = null,
    ) {
    }

    public static function of(Bridge\Entity\DisplayContext $context, string $targetEntityTypeId, string $mode, ?string $label = null): self
    {
        return new self(
            context: $context,
            targetEntityTypeId: $targetEntityTypeId,
            mode: $mode,
            label: $label,
        );
    }

    /**
     * Checks whether a node in the graph is a display mode node.
     */
    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * Makes the node of a display mode from the node id.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $parts = str_starts_with($id, self::PREFIX) ? explode(':', substr($id, \strlen(self::PREFIX)), 3) : [];
        $context = Bridge\Entity\DisplayContext::tryFrom($parts[0] ?? '');
        if (3 !== \count($parts) || null === $context || '' === $parts[1] || '' === $parts[2]) {
            throw new \InvalidArgumentException(\sprintf('A display mode node is %s(view|form):entity_type:mode, got "%s"', self::PREFIX, $id));
        }

        return new self(
            context: $context,
            targetEntityTypeId: $parts[1],
            mode: $parts[2],
        );
    }

    public function id(): Id\NodeId
    {
        return self::for($this->context, $this->targetEntityTypeId, $this->mode);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Makes the node id of a display mode of an entity type.
     */
    public static function for(Bridge\Entity\DisplayContext $context, string $targetEntityTypeId, string $mode): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $context->value . ':' . $targetEntityTypeId . ':' . $mode);
    }

    /**
     * Gets the node properties: the context, entity type and mode, and the
     * label when the mode has one.
     */
    public function props(): Bridge\Props\DisplayModeNodeProps
    {
        $props = [
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Entity->value,
            'context' => $this->context->value,
            'targetEntityType' => $this->targetEntityTypeId,
            'mode' => $this->mode,
        ];
        if (null !== $this->label && '' !== $this->label) {
            $props['label'] = $this->label;
        }

        return Bridge\Props\DisplayModeNodeProps::of($props);
    }
}
