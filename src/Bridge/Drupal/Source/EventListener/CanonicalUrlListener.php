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
 * Links the URLs of the page of each entity to the entity.
 *
 * The page of an entity (CanonicalPath, `/node/12`) is a UrlNode at each of the
 * site base URLs (SiteUrls), in each language the entity is in. Each URL has an
 * edge to the entity (Relation::CANONICAL, with the URL language as
 * `langcode`). A link to the page, or an alias or redirect of the page, then
 * leads to the entity.
 *
 * Only a page the Visitor can see has URLs. A media item has no page when media
 * have no separate page, since the media canonical route is then the edit form.
 * An unpublished entity has no page.
 */
#[AsEntityGraphListener(
    description: 'Links the canonical URL of each entity, such as /node/12 or /taxonomy/term/3, to the entity, on every base URL of the site and in each language.',
)]
final class CanonicalUrlListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'canonical-url';

    public function __construct(
        private readonly Bridge\Url\SiteUrls $urls,
        private readonly Bridge\Url\Visitor $visitor,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $path = Bridge\Url\CanonicalPath::of($event->entity);
        if (null === $path || !$this->visitor->canViewPage($event->entity)) {
            return;
        }
        foreach (array_keys($event->entity->getTranslationLanguages()) as $langcode) {
            foreach ($this->urls->urls($path, (string) $langcode) as $url) {
                $node = $url->node();
                $event->addNode($node, $node->props());
                $event->addEdgeBetween($node->id(), $event->from, Bridge\Source\Edge\Relation::CANONICAL, null, $url->langcode);
            }
        }
    }

    /**
     * Adds the facets of the site URLs, by base URL.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::urls($this->urls),
        );
    }
}
