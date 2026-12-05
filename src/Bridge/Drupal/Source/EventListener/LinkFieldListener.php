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
use Drupal\menu_link_content\MenuLinkContentInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to where the items of each link field lead.
 *
 * Each item of a link field (ReferenceMap::linkFields()), in each language that
 * reads the item, is an edge from the entity to where the item uri leads
 * (LinkUris, Relation::LINK, with the link field as `field`). The uri leads to
 * one of:
 *
 * - a page of the site by the page URL. The uri is a path, `internal:/about`,
 *   `entity:node/12` or `route:…`, at the first base URL with the language
 *   prefix, as Drupal renders the link. Or the uri is absolute, on any base
 *   URL.
 * - the front page (`route:<front>`)
 * - something on another site (a RemoteNode)
 *
 * An item that leads nowhere (`route:<nolink>`, `mailto:`) has no edge. A uri
 * to another site that is written differently from the canonical URL is also a
 * VerbatimLinkNode. The verbatim node has an edge from the entity and on to the
 * remote node (CollectRevisionEvent::addLink()).
 *
 * The link field of a redirect (Redirect module) is not read. RedirectListener
 * links the redirect destination from the redirect source URLs. The link field
 * of a disabled menu link is in neither the default nor the latest perspective,
 * since the menu contains the link (MenuGraphSource).
 */
#[AsEntityGraphListener(
    description: 'Links entities to where their link fields point: pages on this site by URL (paths, entity: and route: links, and the front page), and pages and videos on other sites.',
    modules: ['link'],
)]
final class LinkFieldListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'link-field';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Bridge\Url\LinkUris $uris,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $entity = $event->entity;
        if ('redirect' === $entity->getEntityTypeId()) {
            return;
        }
        $enabled = !$entity instanceof MenuLinkContentInterface || $entity->isEnabled();
        foreach ($this->references->linkFields($entity->getEntityTypeId(), $entity->bundle()) as $field) {
            foreach ($event->translations($field->translatable) as $langcode => $translation) {
                foreach ($translation->get($field->name) as $item) {
                    $uri = $item->get('uri')->getValue();
                    if (!is_string($uri)) {
                        continue;
                    }
                    foreach ($this->uris->nodes($uri, $langcode) as [$node, $nodeProps, $in]) {
                        $event->addLink($uri, $node, $nodeProps, Bridge\Source\Edge\Relation::LINK, $field->name, $in, $enabled);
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
