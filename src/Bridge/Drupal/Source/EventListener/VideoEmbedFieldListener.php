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
use Dpi\Graph\Source;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the videos in their video embed fields.
 *
 * A video embed field (ReferenceMap::videoEmbedFields()) holds video URLs. Any
 * entity can have one, such as a node, a paragraph or a media item.
 *
 * Each URL adds an edge from the entity to a RemoteNode. The relation is
 * Relation::REMOTE_MEDIA, and the edge names the field. A translatable field
 * adds an edge for each translation.
 *
 * The canonical URL of the video (RemoteUrls) decides the node. A YouTube or
 * Vimeo video in a field is therefore the same node as remote media of that
 * video, and as a link to that video.
 *
 * The listener fetches nothing. The graph has neither the provider title nor
 * the thumbnail of the video.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the videos in their Video Embed Field fields, such as a YouTube or Vimeo video. A video is the same graph node as remote media of that video.',
    modules: ['video_embed_field'],
)]
final class VideoEmbedFieldListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'video-embed-field';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Source\Remote\RemoteUrls $urls,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        foreach ($this->references->videoEmbedFields($entity->getEntityTypeId(), $entity->bundle()) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach ($translation->get($field->name) as $item) {
                    $url = $item->get('value')->getValue();
                    $resource = is_string($url) ? $this->urls->resource($url) : null;
                    if (null === $resource) {
                        continue;
                    }
                    $node = Source\Remote\RemoteNode::of($resource);
                    $event->addNode(node: $node, props: $node->props());
                    $event->addEdge(
                        to: $node->id(),
                        relation: Bridge\Source\Edge\Relation::REMOTE_MEDIA,
                        field: $field->name,
                        langcode: $langcode,
                    );
                }
            }
        }
    }

    /**
     * Adds the facets of remote media, by provider.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::remote(),
        );
    }
}
