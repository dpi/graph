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
use Drupal\media\MediaInterface;
use Drupal\media\Plugin\media\Source\OEmbedInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links remote media to the remote resource that the media URL points to.
 *
 * A media item whose source is oEmbed, such as the core Remote video, has an
 * edge to a RemoteNode (Relation::REMOTE_MEDIA, with the source field as
 * `field`). The node uses the canonical URL (RemoteUrls). For a YouTube or
 * Vimeo video, the node is the same however the URL was written. For other
 * URLs, the node is the page itself (`remote:web:…`).
 *
 * Only the URL decides the node. Nothing is fetched, so neither the provider
 * title nor the thumbnail is in the graph.
 */
#[AsEntityGraphListener(
    description: 'Links remote media, such as a YouTube or Vimeo video or any other oEmbed URL, to the video or page it points to. A video has one node, whichever form of its URL is used.',
    modules: ['media'],
)]
final class RemoteMediaListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'remote-media';

    public function __construct(
        private readonly Source\Remote\RemoteUrls $urls,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $media = $event->entity;
        if (!$media instanceof MediaInterface || !$media->getSource() instanceof OEmbedInterface) {
            return;
        }
        $field = $media->getSource()->getConfiguration()['source_field'] ?? null;
        if (!is_string($field) || !$media->hasField($field)) {
            return;
        }
        foreach ($event->translations($media->get($field)->getFieldDefinition()->isTranslatable()) as $langcode => $translation) {
            $url = $translation->get($field)->value;
            $resource = is_string($url) ? $this->urls->resource($url) : null;
            if (null !== $resource) {
                $node = Source\Remote\RemoteNode::of($resource);
                $event->addNode(node: $node, props: $node->props());
                $event->addEdge(
                    to: $node->id(),
                    relation: Bridge\Source\Edge\Relation::REMOTE_MEDIA,
                    field: $field,
                    langcode: $langcode,
                );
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
