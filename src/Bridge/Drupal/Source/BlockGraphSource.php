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
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;

/**
 * The `drupal-blocks` source: the block layout of one theme.
 *
 * The theme is the front-end theme. Each theme region (ThemeRegionNode) and
 * each enabled block placed in a region is a node. The region has an edge to
 * each block in the region. The menus that menu blocks place are also added.
 *
 * A block that places block content has an edge to the block content. The block
 * content ids are looked up by uuid, in one query for every block. Each region
 * and block is a separate Manifest.
 */
#[Source\AsGraphSource(
    name: 'drupal-blocks',
    label: 'Block layout',
    description: 'The blocks placed in each theme, and the block content and menus they show.',
)]
final class BlockGraphSource implements Sync\ManifestSourceInterface
{
    use Sync\FromManifests;

    /**
     * The plugin of a block that places block content by uuid, such as
     * `block_content:uuid`.
     *
     * @internal
     */
    public const BLOCK_CONTENT_PLUGIN = 'block_content';

    /**
     * The plugin of a block that places a menu by id, such as
     * `system_menu_block:main`.
     *
     * @internal
     */
    public const MENU_PLUGIN = 'system_menu_block';

    /**
     * The theme whose blocks are loaded.
     */
    private readonly Block\Theme $theme;

    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly ConfigFactoryInterface $configFactory,
        private readonly ThemeHandlerInterface $themeHandler,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
        $this->theme = Block\Theme::front();
    }

    /**
     * Gets the regions and enabled blocks of the theme.
     */
    public function nodeCount(): int
    {
        // Return early when block.module is not installed.
        if (!$this->hasBlocks()) {
            return 0;
        }
        $theme = $this->theme->resolve($this->configFactory);

        return count($this->regions($theme)) + (int) $this->ids->query('block')->condition('theme', $theme)->condition('status', true)->count()->execute();
    }

    /**
     * @return \Generator<Sync\Manifest>
     *   the manifest of each region of the theme, each enabled block, and each
     *   menu that those blocks place
     */
    public function manifests(): \Generator
    {
        if (!$this->hasBlocks()) {
            return;
        }
        $theme = $this->theme->resolve($this->configFactory);

        // the regions, keyed by region
        $regions = [];
        foreach ($this->regions($theme) as $region => $label) {
            $regions[$region] = true;

            yield self::singleNodeManifest(Bridge\Node\ThemeRegionNode::of($theme, $region), Bridge\Node\ThemeRegionNode::of($theme, $region)->props($label));
        }

        $blocks = $this->entityTypeManager->getStorage('block')->loadByProperties(['theme' => $theme, 'status' => true]);
        $blockContent = $this->blockContentIds($blocks);
        $menus = $this->menus($blocks);
        foreach ($blocks as $block) {
            $node = Bridge\Node\DrupalConfigEntityNode::fromEntity($block);
            $region = Bridge\Node\ThemeRegionNode::of($theme, (string) $block->getRegion());
            if (!isset($regions[$region->region])) {
                $regions[$region->region] = true;

                yield self::singleNodeManifest($region, $region->props());
            }

            $manifest = new Sync\Manifest($node->id());
            $manifest->addNode($node, $node->props()->with([
                'theme' => (string) $block->getTheme(),
                'region' => (string) $block->getRegion(),
                'plugin' => $block->getPluginId(),
                'weight' => (int) $block->getWeight(),
            ]));
            $manifest->addEdge($region->id(), $node->id(), Edge\References::edge(Edge\Relation::BLOCK, null, Edge\EdgeSet::LANGCODE_ALL));

            [$plugin, $derivative] = explode(':', $block->getPluginId(), 2) + [1 => ''];
            // a block of a menu that is gone leads nowhere
            $menu = self::MENU_PLUGIN === $plugin ? $menus[$derivative] ?? null : null;
            if (null !== $menu) {
                $manifest->addNode($menu, $menu->props());
            }
            $content = self::BLOCK_CONTENT_PLUGIN === $plugin ? $blockContent[$derivative] ?? null : null;
            if (null !== $content) {
                $manifest->addNode(Bridge\Node\DrupalEntityNode::fromStored($content, Props\NodeProps::of()), Bridge\Node\DrupalEntityNode::idProps($content));
            }
            $to = '' === $derivative ? null : $content ?? $menu?->id();
            if (null !== $to) {
                $manifest->addEdge($node->id(), $to, Edge\References::edge(Edge\Relation::BLOCK_PLUGIN, null, Edge\EdgeSet::LANGCODE_ALL));
            }

            yield $manifest;
        }
    }

    /**
     * Loads the existing menus that the menu blocks place, in one query.
     *
     * @param array<array-key, \Drupal\block\BlockInterface> $blocks
     *
     * @return array<string, Bridge\Node\DrupalConfigEntityNode>
     *   keyed by menu id
     */
    private function menus(array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            [$plugin, $derivative] = explode(':', $block->getPluginId(), 2) + [1 => ''];
            if (self::MENU_PLUGIN === $plugin && '' !== $derivative) {
                $ids[$derivative] = true;
            }
        }

        $menus = [];
        foreach ([] === $ids ? [] : $this->entityTypeManager->getStorage('menu')->loadMultiple(array_keys($ids)) as $id => $menu) {
            $menus[(string) $id] = Bridge\Node\DrupalConfigEntityNode::fromEntity($menu);
        }

        return $menus;
    }

    /**
     * Makes a manifest that contains one node and no edges, with the node as
     * the manifest origin.
     */
    private static function singleNodeManifest(Node\NodeInterface $node, Props\NodePropsInterface $props): Sync\Manifest
    {
        $manifest = new Sync\Manifest($node->id());
        $manifest->addNode($node, $props);

        return $manifest;
    }

    /**
     * Looks up the node ids of the block content that blocks place, by uuid, in
     * one query.
     *
     * Returns none when the Block Content module is not installed.
     *
     * @param array<array-key, \Drupal\block\BlockInterface> $blocks
     *
     * @return array<string, Id\NodeId>
     */
    private function blockContentIds(array $blocks): array
    {
        $uuids = [];
        foreach ($blocks as $block) {
            [$plugin, $derivative] = explode(':', $block->getPluginId(), 2) + [1 => ''];
            if (self::BLOCK_CONTENT_PLUGIN === $plugin && '' !== $derivative) {
                $uuids[] = $derivative;
            }
        }
        $ids = [];
        foreach ($this->ids->byUuid(self::BLOCK_CONTENT_PLUGIN, $uuids) as $uuid => $id) {
            $ids[$uuid] = Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of(self::BLOCK_CONTENT_PLUGIN, $id));
        }

        return $ids;
    }

    private function hasBlocks(): bool
    {
        return $this->entityTypeManager->hasDefinition('block');
    }

    /**
     * @return array<string, string>
     *   the regions that a theme declares, region => region name. Returns none
     *   for a theme that is not installed.
     */
    private function regions(string $theme): array
    {
        if (!$this->themeHandler->themeExists($theme)) {
            return [];
        }
        $regions = [];
        foreach ($this->themeHandler->getTheme($theme)->info['regions'] ?? [] as $region => $label) {
            if (is_string($region) && (is_string($label) || $label instanceof \Stringable)) {
                $regions[$region] = (string) $label;
            }
        }

        return $regions;
    }
}
