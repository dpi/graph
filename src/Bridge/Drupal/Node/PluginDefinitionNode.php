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
 * A plugin definition as a graph node.
 *
 * The id is `drupal:plugin-definition:plugin_type:plugin_id`, such as
 * `drupal:plugin-definition:field.formatter:entity_reference_label`.
 * Configuration names these plugins by plugin id. For example, the field widget
 * or formatter of an entity display.
 *
 * The node is the definition, not an instance with settings.
 *
 * The node `type` is `plugin_definition`. The node has `pluginType`
 * (`field.widget`, `field.formatter`, as the plugin managers are named) and
 * `pluginId`. The node has `provider` and `label` when the definition has them
 * (PluginDefinitionNodeProps).
 */
final class PluginDefinitionNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:plugin-definition:';

    /**
     * The `type` of a plugin definition node, where an entity node has the
     * entity type.
     */
    public const NODE_TYPE = 'plugin_definition';

    private function __construct(
        public readonly string $pluginType,
        public readonly string $pluginId,
        private readonly ?string $provider = null,
        private readonly ?string $label = null,
    ) {
    }

    /**
     * @param array<mixed>|null $definition
     *   the plugin definition, or null when there is none. For example, when
     *   the module that provided the plugin is uninstalled.
     */
    public static function of(string $pluginType, string $pluginId, ?array $definition = null): self
    {
        $provider = $definition['provider'] ?? null;
        $label = $definition['label'] ?? null;

        return new self(
            pluginType: $pluginType,
            pluginId: $pluginId,
            provider: \is_string($provider) ? $provider : null,
            label: (\is_string($label) || $label instanceof \Stringable) ? (string) $label : null,
        );
    }

    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * Makes the node of a plugin definition from the node id.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $parts = str_starts_with($id, self::PREFIX) ? explode(':', substr($id, \strlen(self::PREFIX)), 2) : [];
        if (2 !== \count($parts) || '' === $parts[0] || '' === $parts[1]) {
            throw new \InvalidArgumentException(\sprintf('A plugin definition node is %splugin_type:plugin_id, got "%s"', self::PREFIX, $id));
        }

        return new self(
            pluginType: $parts[0],
            pluginId: $parts[1],
        );
    }

    public function id(): Id\NodeId
    {
        return self::for($this->pluginType, $this->pluginId);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Makes the node id of a plugin definition from the plugin type and plugin
     * id.
     */
    public static function for(string $pluginType, string $pluginId): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $pluginType . ':' . $pluginId);
    }

    /**
     * Gets the node properties: the plugin type and id, and the provider and
     * label when the definition has them.
     */
    public function props(): Bridge\Props\PluginDefinitionNodeProps
    {
        $props = [
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Entity->value,
            'pluginType' => $this->pluginType,
            'pluginId' => $this->pluginId,
        ];
        if (null !== $this->provider && '' !== $this->provider) {
            $props['provider'] = $this->provider;
        }
        if (null !== $this->label && '' !== $this->label) {
            $props['label'] = $this->label;
        }

        return Bridge\Props\PluginDefinitionNodeProps::of($props);
    }
}
