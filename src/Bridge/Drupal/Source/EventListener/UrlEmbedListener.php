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
 * Links entities to the URLs embedded in formatted text with URL Embed.
 *
 * The HTML of a formatted text field (ReferenceMap::textFields()) embeds a
 * URL with the `<drupal-url>` element of the URL Embed module
 * (HtmlUrlEmbeds::drupalUrl()). The element is read from the text as written.
 *
 * Each URL adds an edge from the entity to a RemoteNode. The relation is
 * Relation::REMOTE_MEDIA, and the edge names the text field. A translatable
 * field adds an edge for each translation.
 *
 * The canonical URL (RemoteUrls) decides the node. An embedded YouTube or
 * Vimeo video is therefore the same node as remote media of that video, and
 * as a link to that video. Any other URL is the node of the page.
 *
 * Nothing is fetched. A URL in plain text that the "Convert URLs to URL
 * embeds" filter would embed is not read, because that filter fetches the URL
 * to decide.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the URLs embedded in their formatted text with the URL Embed module, such as a video or a post on another site. A YouTube or Vimeo video is the same graph node as remote media of that video.',
    modules: ['text', 'url_embed'],
    extensions: ['dom'],
)]
final class UrlEmbedListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'url-embed';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Source\Remote\RemoteUrls $urls,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->textHtml($this->references) as $text) {
            foreach (Bridge\Html\HtmlUrlEmbeds::drupalUrl($text->html) as $url) {
                $resource = $this->urls->resource($url);
                if (null === $resource) {
                    continue;
                }
                $node = Source\Remote\RemoteNode::of($resource);
                $event->addNode(node: $node, props: $node->props());
                $event->addEdge(
                    to: $node->id(),
                    relation: Bridge\Source\Edge\Relation::REMOTE_MEDIA,
                    field: $text->field->name,
                    langcode: $text->langcode,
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
