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
use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Menu\MenuTreeStorageInterface;
use Drupal\system\MenuInterface;

/**
 * The `drupal-menus` source: the menus of the menu settings, and their links.
 *
 * The menu settings (MenuSettings) say which menus are read. No menu is read
 * when the menu settings have no menus.
 *
 * The tree of links in each menu is read from the Drupal menu tree
 * (MenuTreeStorageInterface), so every link that Drupal renders is read.
 *
 * Only links that Drupal shows are read. A disabled link is skipped, and so is
 * every link under a disabled link.
 *
 * Each menu is one Manifest, with the menu node as the origin.
 *
 * @implements ConfigurableSourceInterface<MenuSettings>
 *
 * @phpstan-type MenuLinkDefinition array{id: string, menu_name: string, parent: string, route_name: ?string, route_parameters: ?array<string, mixed>, url: string, title: mixed, provider: string, enabled: int|string, metadata: ?array<string, mixed>}
 */
#[Source\AsGraphSource(
    name: 'drupal-menus',
    label: 'Menus',
    description: 'Menus and their links, to and from content.',
)]
final class MenuGraphSource implements Sync\ManifestSourceInterface, ConfigurableSourceInterface
{
    use Sync\FromManifests;

    /**
     * The `field` of the edge from a content link to where the link leads.
     *
     * The field is the link field of the menu_link_content entity.
     */
    public const LINK_FIELD = 'link';

    /**
     * The provider of a content link.
     *
     * The definition of a content link names the link entity
     * (`metadata.entity_id`).
     */
    public const CONTENT_PROVIDER = 'menu_link_content';

    /**
     * The menu settings to use, or null to use the menu settings of the
     * current namespace (EntityGraphDispatcherLocator::currentSourceSettings()).
     */
    private ?MenuSettings $settings = null;

    /**
     * @param EntityGraphDispatcherLocator|null $namespaces
     *   the settings of each source for each namespace. When null, no menu
     *   is read unless withMenuSettings() sets the menu settings.
     */
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly MenuTreeStorageInterface $tree,
        private readonly Bridge\Url\LinkUris $uris,
        private readonly ?EntityGraphDispatcherLocator $namespaces = null,
    ) {
    }

    public static function settingsClass(): string
    {
        return MenuSettings::class;
    }

    /**
     * Makes a copy that uses these menu settings for every namespace.
     *
     * @param MenuSettings|null $settings
     *   null to use the menu settings of the current namespace
     */
    #[\NoDiscard]
    public function withMenuSettings(?MenuSettings $settings): self
    {
        return clone($this, ['settings' => $settings]);
    }

    /**
     * Gets the menu settings in use.
     *
     * These are the menu settings from withMenuSettings(), or else the menu
     * settings of the current namespace.
     */
    public function menuSettings(): MenuSettings
    {
        return $this->settings ?? $this->namespaces?->currentSourceSettings(self::class) ?? new MenuSettings();
    }

    /**
     * The number of menus read, plus the number of visible links in those menus
     * that are not content links.
     */
    public function nodeCount(): int
    {
        $count = 0;
        foreach (array_keys($this->menus()) as $menuId) {
            $links = static::visibleLinks($this->links((string) $menuId));
            $count += 1 + count(array_filter($links, static fn (array $link): bool => null === static::contentLinkNodeId($link)));
        }

        return $count;
    }

    /**
     * @return \Generator<Sync\Manifest>
     *   one manifest per menu, with the menu node, the nodes of the visible
     *   links in the menu that are not content links, the URL nodes those links
     *   lead to, and the edges between those nodes
     */
    public function manifests(): \Generator
    {
        foreach ($this->menus() as $menuId => $menu) {
            // The menu:
            $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($menu);
            $manifest = new Sync\Manifest($node->id());
            $manifest->addNode(node: $node, props: $node->props());

            $addEdge = static function (Id\NodeId $from, Id\NodeId $to, string $relation, ?string $field = null, string $langcode = Edge\EdgeSet::LANGCODE_ALL) use ($manifest): void {
                $manifest->addEdge($from, $to, Edge\References::edge($relation, $field, $langcode));
            };

            // Menu links:
            $links = static::visibleLinks($this->links((string) $menuId));
            foreach ($links as $id => $link) {
                $nodeId = static::contentLinkNodeId($link);
                $linkField = null === $nodeId ? null : static::LINK_FIELD;
                if (null === $nodeId) {
                    $linkNode = Bridge\Node\MenuLinkNode::fromPluginId($id);
                    $nodeId = $linkNode->id();
                    $manifest->addNode(node: $linkNode, props: Bridge\Node\MenuLinkNode::props($link));
                } else {
                    $manifest->addNode(node: Bridge\Node\DrupalEntityNode::fromStored($nodeId, Props\NodeProps::of()), props: Bridge\Node\DrupalEntityNode::idProps($nodeId));
                }

                $parent = $links[$link['parent']] ?? null;
                if (null === $parent) {
                    // If there's no parent then link to the menu node.
                    $addEdge($node->id(), $nodeId, Edge\Relation::MENU_LINK);
                } else {
                    // Otherwise an edge from the parent link.
                    $addEdge(static::contentLinkNodeId($parent) ?? Bridge\Node\MenuLinkNode::for($link['parent']), $nodeId, Edge\Relation::CHILD_LINK);
                }

                // Link target is an entity:
                $entityNodeId = $this->canonicalEntityNodeId($link);
                if (null !== $entityNodeId) {
                    $manifest->addNode(node: Bridge\Node\DrupalEntityNode::fromStored($entityNodeId, Props\NodeProps::of()), props: Bridge\Node\DrupalEntityNode::idProps($entityNodeId));
                    $addEdge($nodeId, $entityNodeId, Edge\Relation::LINK, $linkField);
                }

                // Link target when not an entity:
                $uri = static::linkUri($link);
                foreach (null === $uri ? [] : $this->uris->nodes($uri, Edge\EdgeSet::LANGCODE_ALL) as [$to, $toProps, $langcode]) {
                    $manifest->addNode(node: $to, props: $toProps);
                    $addEdge($nodeId, $to->id(), Edge\Relation::LINK, $linkField, $langcode);
                }
            }

            yield $manifest;
        }
    }

    /**
     * Loads the menus of the menu settings that exist.
     *
     * @return array<string, MenuInterface>
     *   keyed by menu id
     */
    private function menus(): array
    {
        $ids = $this->menuSettings()->menus;

        return [] !== $ids && $this->entityTypeManager->hasDefinition('menu') ? $this->entityTypeManager->getStorage('menu')->loadMultiple($ids) : [];
    }

    /**
     * Loads every link in a menu, enabled or not, as stored in the menu tree.
     *
     * @return array<string, MenuLinkDefinition>
     *   keyed by plugin id
     */
    private function links(string $menuId): array
    {
        /** @var array<string, MenuLinkDefinition> $links */
        $links = $this->tree->loadByProperties(['menu_name' => $menuId]);

        return $links;
    }

    /**
     * Filters the links to those that Drupal shows.
     *
     * A link is shown when the link is enabled and has no disabled link above
     * in the tree, since Drupal hides every link under a disabled link.
     *
     * @param array<string, MenuLinkDefinition> $links
     *   every link in a menu, keyed by plugin id
     *
     * @return array<string, MenuLinkDefinition>
     *   keyed by plugin id
     */
    private static function visibleLinks(array $links): array
    {
        $visible = [];
        foreach ($links as $id => $link) {
            // Walk up the tree towards the menu while each link is enabled. The
            // step limit guards against a cycle.
            for ($up = $link, $steps = count($links); (bool) $up['enabled'] && $steps > 0; --$steps) {
                if (!isset($links[$up['parent']])) {
                    $visible[$id] = $link;
                    break;
                }
                $up = $links[$up['parent']];
            }
        }

        return $visible;
    }

    /**
     * Gets the node id of the entity of a content link, such as
     * `drupal:entity:menu_link_content:3`.
     *
     * Returns null when the link is not a content link.
     *
     * @param MenuLinkDefinition $link
     */
    private static function contentLinkNodeId(array $link): ?Id\NodeId
    {
        $entityId = $link['metadata']['entity_id'] ?? null;

        return static::CONTENT_PROVIDER === $link['provider'] && (is_int($entityId) || (is_string($entityId) && '' !== $entityId))
            ? Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of(static::CONTENT_PROVIDER, $entityId))
            : null;
    }

    /**
     * Gets the destination of a link as a link field URI, for LinkUris.
     *
     * The URI is the route (`route:name;param=value`) when the link has one.
     * Otherwise the URI is the URL (`https://…`, `base:…`, `internal:…`).
     * Returns null when the link has neither.
     *
     * @param MenuLinkDefinition $link
     */
    private static function linkUri(array $link): ?string
    {
        $route = $link['route_name'];
        if (null !== $route && '' !== $route) {
            $parameters = $link['route_parameters'] ?? [];

            return 'route:' . $route . ([] === $parameters ? '' : ';' . http_build_query($parameters));
        }

        return '' !== $link['url'] ? $link['url'] : null;
    }

    /**
     * Gets the node id of the content entity whose canonical page is the route
     * of a link.
     *
     * For example, `entity.node.canonical` with a `node` parameter. Returns
     * null for any other route.
     *
     * @param MenuLinkDefinition $link
     */
    private function canonicalEntityNodeId(array $link): ?Id\NodeId
    {
        $route = $link['route_name'];
        if (null === $route || 1 !== preg_match('/^entity\.([^.]+)\.canonical$/', $route, $matches)) {
            return null;
        }
        $entityTypeId = $matches[1];
        $id = $link['route_parameters'][$entityTypeId] ?? null;
        if (!(is_int($id) || (is_string($id) && '' !== $id)) || !$this->entityTypeManager->getDefinition($entityTypeId, false) instanceof ContentEntityTypeInterface) {
            return null;
        }

        return Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of($entityTypeId, $id));
    }
}
