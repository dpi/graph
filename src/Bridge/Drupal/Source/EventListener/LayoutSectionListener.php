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
use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Layout\LayoutPluginManagerInterface;
use Drupal\layout_builder\Section;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the Layout Builder sections of the entity layout override.
 *
 * The layout override is read from ReferenceMap::layoutFields(). Each section
 * is a node (LayoutSectionNode), with an edge from the entity
 * (Relation::SECTION, with the layout field as `field`). Each section has an
 * edge to each inline block and each reusable block in the section
 * (Relation::COMPONENT, with the `region`).
 *
 * An inline block names a block content revision, and a reusable block names
 * the block content uuid (`block_content:uuid`). The block ids are looked up in
 * one query for each kind of block per chunk, without loading the block
 * content.
 *
 * An inline block is collected with the entity whose layout contains the
 * block. That entity is the owner of the inline block. Each revision of the
 * owner owns the block content revisions in the layout of the revision
 * (ownInlineBlocks()). In a chunk of block contents, each inline block is
 * named as owned (markInlineBlocks()).
 *
 * The exception is an inline block in the default layout of a bundle. No
 * content entity has that layout, so the block has no owner. The block is
 * collected from the revisions of the block content.
 *
 * An inline block in the layout of a block content is not owned.
 */
#[AsEntityGraphListener(
    description: 'Links entities laid out with Layout Builder to each section of their layout, and each section to the blocks placed in it.',
    modules: ['layout_builder'],
)]
final class LayoutSectionListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'layout-section';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Entity\EntityIds $ids,
        private readonly Bridge\Source\Embed\InlineBlocks $inlineBlocks,
        #[Autowire(service: 'plugin.manager.core.layout')]
        private readonly ?LayoutPluginManagerInterface $layouts = null,
    ) {
    }

    /**
     * Names the inline blocks of a chunk of block contents as owned.
     */
    #[AsEventListener]
    public function markInlineBlocks(Bridge\Source\Event\ChunkLoadedEvent $event): void
    {
        if ('block_content' !== $event->entityTypeId) {
            return;
        }
        /** @var list<int|string>|null $inDefaultLayouts the inline blocks in the default layouts, once looked up */
        $inDefaultLayouts = null;
        foreach ($event->entities as $entity) {
            if ($entity instanceof BlockContentInterface && !$entity->isReusable() && !in_array($this->ids->id('block_content', $entity), $inDefaultLayouts ??= $this->inlineBlocks->inDefaultLayouts(), true)) {
                $event->setOwned($entity);
            }
        }
    }

    /**
     * Names the inline block revisions in the layout of a revision as owned
     * by the revision.
     */
    #[AsEventListener]
    public function ownInlineBlocks(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        if ('block_content' === $event->entity->getEntityTypeId()) {
            return;
        }
        foreach ($this->inlineBlocks->revisionIds($event->entity) as $revisionId) {
            $event->ownRevision('block_content', $revisionId);
        }
    }

    #[AsEventListener(priority: 300)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        $entityTypeId = $entity->getEntityTypeId();
        foreach ($this->references->layoutFields($entityTypeId, $entity->bundle()) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach ($translation->get($field->name) as $delta => $item) {
                    $section = $item->section ?? null;
                    if (!$section instanceof Section) {
                        continue;
                    }
                    $node = Bridge\Node\LayoutSectionNode::fromSection($section, Bridge\Entity\EntityId::fromEntity($entity), (int) $delta);
                    $event->addNode($node, $node->props());
                    $event->addEdge(
                        to: $node->id(),
                        relation: Bridge\Source\Edge\Relation::SECTION,
                        field: $field->name,
                        langcode: $langcode,
                    );

                    foreach ($section->getComponents() as $component) {
                        $pluginId = $component->getPluginId();
                        $configuration = $component->get('configuration');
                        $revision = is_array($configuration) ? $configuration['block_revision_id'] ?? null : null;
                        if (str_starts_with($pluginId, 'inline_block:') && (is_int($revision) || (is_string($revision) && '' !== $revision))) {
                            $event->load->defer(new Bridge\Source\Embed\InlineBlock(
                                revision: (string) $revision,
                                section: $node->id(),
                                region: $component->getRegion(),
                                langcode: $langcode,
                                default: $event->default,
                                latest: $event->latestIn($langcode),
                                origin: $event->from,
                                past: $event->past,
                                forward: $event->forwardIn($langcode),
                            ));
                        } elseif (str_starts_with($pluginId, 'block_content:') && 'block_content:' !== $pluginId) {
                            $event->load->defer(new Bridge\Source\Embed\ReusableBlock(
                                uuid: substr($pluginId, strlen('block_content:')),
                                section: $node->id(),
                                region: $component->getRegion(),
                                langcode: $langcode,
                                default: $event->default,
                                latest: $event->latestIn($langcode),
                                origin: $event->from,
                                past: $event->past,
                                forward: $event->forwardIn($langcode),
                            ));
                        }
                    }
                }
            }
        }
    }

    /**
     * Adds an edge from each section to the inline blocks and reusable blocks
     * found in the section.
     *
     * One query looks up the block content ids of the inline block revisions.
     * Another query looks up the block content ids of the reusable block uuids.
     *
     * A uuid that matches no block content has no edge.
     */
    #[AsEventListener(priority: 200)]
    public function resolveBlocks(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        $blocks = $event->load->takeDeferred(Bridge\Source\Embed\InlineBlock::class);
        $reusable = $event->load->takeDeferred(Bridge\Source\Embed\ReusableBlock::class);
        if (!$this->entityTypeManager->hasDefinition('block_content')) {
            return;
        }

        if ([] !== $reusable) {
            $ids = $this->ids->byUuid('block_content', array_map(static fn (Bridge\Source\Embed\ReusableBlock $block): string => $block->uuid, $reusable));
            foreach ($reusable as $block) {
                $id = $ids[$block->uuid] ?? null;
                if (null !== $id) {
                    $event->load->addEdge($block->edge($id));
                }
            }
        }

        if ([] === $blocks) {
            return;
        }
        $revisionKey = $this->ids->key('block_content', 'revision');
        $revisions = array_map(static fn (Bridge\Source\Embed\InlineBlock $block): string => $block->revision, $blocks)
            |> array_unique(...)
            |> array_values(...);
        $ids = Bridge\Source\Load\QueryResults::ids($this->ids->query('block_content')->allRevisions()->condition($revisionKey, $revisions, 'IN'));

        foreach ($blocks as $block) {
            $id = $ids[$block->revision] ?? null;
            if (null !== $id) {
                $event->load->addEdge($block->edge($id));
            }
        }
    }

    /**
     * Adds the facets of Layout Builder sections, by layout.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::sections($this->layouts),
        );
    }
}
