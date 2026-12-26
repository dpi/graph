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
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the pages that their iframe fields show.
 *
 * Each item of a field of the Iframe module (ReferenceMap::IFRAME_TYPE), in
 * each language that reads the item, is an edge from the entity to where the
 * item `url` leads (LinkUris, Relation::LINK, with the iframe field as
 * `field`). The Iframe module stores the `url` as a link field stores a uri,
 * so the `url` leads to one of:
 *
 * - something on another site (a RemoteNode), such as a map or a video player
 * - a page of the site by the page URL. The `url` is a path
 *   (`internal:/about`, `entity:node/12`), or an absolute URL on a base URL.
 * - the front page (`route:<front>`)
 *
 * Any entity can have such a field. The source field of an inline frame media
 * item (Media Inline Frame module) is such a field, so the media item has an
 * edge to the page in the frame.
 *
 * A `url` to another site that is written differently from the canonical URL
 * is also a VerbatimLinkNode (CollectRevisionEvent::addLink()). A `url` with a
 * token (Token module) is read as written, so a `url` that is only a token
 * has no edge.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the pages that their Iframe fields show: pages and videos on other sites, and pages on this site by URL. Covers the inline frame media of the Media Inline Frame module.',
    modules: ['iframe'],
)]
final class IframeFieldListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'iframe-field';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Bridge\Url\LinkUris $uris,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        foreach ($this->references->urlFields($entity->getEntityTypeId(), $entity->bundle(), Bridge\Field\ReferenceMap::IFRAME_TYPE) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach ($translation->get($field->name) as $item) {
                    $uri = $item->get('url')->getValue();
                    if (!is_string($uri)) {
                        continue;
                    }
                    foreach ($this->uris->nodes($uri, $langcode) as [$node, $nodeProps, $in]) {
                        $event->addLink($uri, $node, $nodeProps, Bridge\Source\Edge\Relation::LINK, $field->name, $in);
                    }
                }
            }
        }
    }

    /**
     * Adds the facets of remote media by provider, and of links as written.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::remote(),
            Bridge\Facet\DrupalFacets::verbatimLinks(),
        );
    }
}
