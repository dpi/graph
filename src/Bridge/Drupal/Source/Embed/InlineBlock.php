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
use Dpi\Graph\Bridge\Drupal\Source\Edge\EdgeSet;
use Dpi\Graph\Id;

/**
 * An inline block placed in a Layout Builder section.
 *
 * The block is found in one language of a revision. An inline block names a
 * block content revision, so the inline block becomes an edge once the block id
 * is known.
 *
 * @internal
 */
final readonly class InlineBlock
{
    /**
     * @param Id\NodeId $section
     *   the section node id
     * @param string $region
     *   the region of the section that contains the block, used as the edge
     *   `region`
     * @param string $langcode
     *   a language, or EdgeSet::LANGCODE_ALL for a layout that is not
     *   translatable
     * @param Id\NodeId $origin
     *   the node id of the entity whose layout contains the block
     */
    public function __construct(
        public string $revision,
        public Id\NodeId $section,
        public string $region,
        public string $langcode,
        public bool $default,
        public bool $latest,
        public Id\NodeId $origin,
        public bool $past = false,
        public ?bool $forward = null,
    ) {
    }

    /**
     * Makes the edge from the section to the block, with this block id.
     */
    public function edge(int|string $id): Bridge\Source\Edge\DrupalEntityReferenceEdge
    {
        return new Bridge\Source\Edge\DrupalEntityReferenceEdge(
            from: $this->section,
            to: Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('block_content', $id)),
            relation: Bridge\Source\Edge\Relation::COMPONENT,
            field: null,
            langcode: $this->langcode,
            default: $this->default,
            latest: $this->latest,
            origin: $this->origin,
            props: ['region' => $this->region],
            past: $this->past,
            forward: $this->forward,
        );
    }
}
