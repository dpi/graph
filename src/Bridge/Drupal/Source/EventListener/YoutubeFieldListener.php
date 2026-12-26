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
 * Links entities to the videos in their YouTube fields.
 *
 * A field of the YouTube Field module (ReferenceMap::YOUTUBE_TYPE) stores the
 * URL of each video as entered (`input`), and the id of the video
 * (`video_id`). Any entity can have one, such as a node or a paragraph.
 *
 * Each item adds an edge from the entity to a RemoteNode. The relation is
 * Relation::REMOTE_MEDIA, and the edge names the field. A translatable field
 * adds an edge for each translation.
 *
 * The node is the node of the video id, since the module shows the video by
 * the id. An item without an id uses the URL as entered. A video in a field is
 * therefore the same node as remote media of that video, and as a link to
 * that video.
 *
 * Nothing is fetched. The graph has neither the title nor the thumbnail of
 * the video.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the videos in their YouTube Field fields. A video is the same graph node as remote media of that video.',
    modules: ['youtube'],
)]
final class YoutubeFieldListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'youtube-field';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Source\Remote\RemoteUrls $urls,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        foreach ($this->references->urlFields($entity->getEntityTypeId(), $entity->bundle(), Bridge\Field\ReferenceMap::YOUTUBE_TYPE) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach ($translation->get($field->name) as $item) {
                    $videoId = $item->get('video_id')->getValue();
                    $url = is_string($videoId) && '' !== $videoId
                        ? 'https://www.youtube.com/watch?v=' . $videoId
                        : $item->get('input')->getValue();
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
