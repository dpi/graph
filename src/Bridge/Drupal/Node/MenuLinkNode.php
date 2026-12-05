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
 * A menu link that is not an entity, as a graph node.
 *
 * The id is `drupal:menu-link:plugin_id`, such as `drupal:menu-link:user.page`.
 * The link is a static link of a module (`*.links.menu.yml`), a link of a view,
 * or any other menu link plugin. A content link (menu_link_content) is an
 * entity, so has an entity node instead.
 *
 * @phpstan-import-type MenuLinkDefinition from Bridge\Source\MenuGraphSource
 */
final class MenuLinkNode implements Node\NodeInterface, \Stringable
{
    public const PREFIX = 'drupal:menu-link:';

    /**
     * The `type` of a menu link node, where an entity node has the entity type.
     */
    public const NODE_TYPE = 'menu_link';

    private function __construct(
        public readonly string $pluginId,
    ) {
    }

    public static function fromPluginId(string $pluginId): self
    {
        return new self(pluginId: $pluginId);
    }

    /**
     * Checks whether a node in the graph is a menu link node.
     */
    public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool
    {
        $id = $nodeId->value;

        return str_starts_with($id, self::PREFIX);
    }

    /**
     * Makes the node of a menu link from the node id.
     */
    public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static
    {
        $id = $nodeId->value;
        $pluginId = str_starts_with($id, self::PREFIX) ? substr($id, strlen(self::PREFIX)) : '';
        if ('' === $pluginId) {
            throw new \InvalidArgumentException(sprintf('A menu link node is %splugin_id, got "%s"', self::PREFIX, $id));
        }

        return new self(pluginId: $pluginId);
    }

    public function id(): Id\NodeId
    {
        return self::for($this->pluginId);
    }

    public function __toString(): string
    {
        return $this->id()->value;
    }

    /**
     * Makes the node id of a menu link from the menu link plugin id.
     */
    public static function for(string $pluginId): Id\NodeId
    {
        return Id\NodeId::of(self::PREFIX . $pluginId);
    }

    /**
     * Gets the node props from the menu link definition in the menu tree.
     *
     * @param MenuLinkDefinition $definition
     */
    public static function props(array $definition): Bridge\Props\MenuLinkNodeProps
    {
        $props = [
            'type' => self::NODE_TYPE,
            'kind' => EntityKind::Entity->value,
            'pluginId' => $definition['id'],
            'menu' => $definition['menu_name'],
            'provider' => $definition['provider'],
        ];
        $title = $definition['title'] ?? null;
        if ((is_string($title) || $title instanceof \Stringable) && '' !== (string) $title) {
            $props['label'] = (string) $title;
        }

        return Bridge\Props\MenuLinkNodeProps::of($props);
    }
}
