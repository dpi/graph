<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Embed;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\layout_builder\Entity\LayoutEntityDisplayInterface;
use Drupal\layout_builder\Section;

/**
 * Finds the inline blocks in the layouts of Layout Builder.
 *
 * An inline block is a block content that belongs to one layout. Each
 * revision of the layout contains one revision of the block
 * (`block_revision_id`). So the block is embedded in the entity that has the
 * layout, like a paragraph.
 *
 * The blocks are always read from the layouts. The `inline_block_usage` table
 * of Layout Builder is not read, because a block made by other code than
 * Layout Builder has no row in that table.
 *
 * @internal
 */
final class InlineBlocks
{
    public function __construct(
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    /**
     * Finds the block content revisions in the layout of one revision of an
     * entity, in every translation.
     *
     * @return list<string>
     *   block content revision ids
     */
    public function revisionIds(ContentEntityInterface $revision): array
    {
        $revisionIds = [];
        foreach ($revision->getFieldDefinitions() as $name => $definition) {
            if ('layout_section' !== $definition->getType()) {
                continue;
            }
            foreach (array_keys($revision->getTranslationLanguages()) as $langcode) {
                foreach ($revision->getTranslation((string) $langcode)->get($name) as $item) {
                    $section = $item->section ?? null;
                    if ($section instanceof Section) {
                        $revisionIds = [...$revisionIds, ...self::inSection($section)];
                    }
                }
            }
        }

        return array_unique($revisionIds) |> array_values(...);
    }

    /**
     * Finds the inline blocks in the default layouts of the bundles.
     *
     * A default layout is config (an entity view display), so no content
     * entity has these blocks in a layout.
     *
     * @return list<int|string>
     *   block content ids
     */
    public function inDefaultLayouts(): array
    {
        if (!$this->entityTypeManager->hasDefinition('entity_view_display') || !$this->entityTypeManager->hasDefinition('block_content')) {
            return [];
        }
        $revisionIds = [];
        foreach ($this->entityTypeManager->getStorage('entity_view_display')->loadMultiple() as $display) {
            if (!$display instanceof LayoutEntityDisplayInterface || !$display->isLayoutBuilderEnabled()) {
                continue;
            }
            foreach ($display->getSections() as $section) {
                $revisionIds = [...$revisionIds, ...self::inSection($section)];
            }
        }

        return $this->ids->byRevisionId('block_content', $revisionIds)
            |> array_unique(...)
            |> array_values(...);
    }

    /**
     * @return list<string>
     *   the block content revision ids of the inline blocks in a section
     */
    private static function inSection(Section $section): array
    {
        $revisionIds = [];
        foreach ($section->getComponents() as $component) {
            $configuration = $component->get('configuration');
            $revisionId = is_array($configuration) ? $configuration['block_revision_id'] ?? null : null;
            if (str_starts_with($component->getPluginId(), 'inline_block:') && (is_int($revisionId) || (is_string($revisionId) && '' !== $revisionId))) {
                $revisionIds[] = (string) $revisionId;
            }
        }

        return $revisionIds;
    }
}
