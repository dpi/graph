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
use Dpi\Graph\Id;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links the base URLs to the front page (FrontNode), once per load.
 *
 * The root of each base URL (SiteUrls), in each language (`/fr`), has an edge
 * to the front page (Relation::FRONT_PAGE). The front page has an edge to the
 * URLs of the front page path in the site settings (`system.site` `page.front`,
 * such as `/node/12`) at each base URL (Relation::FRONT_PAGE_PATH). Those URLs
 * lead on to the page.
 *
 * Every one of these edges is derived from the front page (Origins).
 */
#[AsEntityGraphListener(
    description: "Links the root of each of the site's base URLs to the front page, and the front page to the page chosen in the site's settings.",
)]
final class FrontPageListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'front-page';

    public function __construct(
        private readonly Bridge\Url\SiteUrls $urls,
        private readonly Bridge\Url\LinkUris $uris,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\EntityTypeLoadingEvent $event): void
    {
        $load = $event->load;
        $id = Id\NodeId::of(Bridge\Node\FrontNode::ID);
        if ($load->has($id)) {
            return;
        }
        $front = $this->uris->front();
        $event->addNode($front, $front->props());

        foreach ($this->urls->urls('/') as $root) {
            $node = $root->node();
            $event->addNode($node, $node->props(), $id);
            $load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: $root->node()->id(),
                to: $id,
                relation: Bridge\Source\Edge\Relation::FRONT_PAGE,
                field: null,
                langcode: $root->langcode,
                in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
                origin: $id,
            ));
        }
        if ('' === $front->path || '/' === $front->path) {
            return;
        }
        foreach ($this->urls->urls($front->path) as $url) {
            $node = $url->node();
            $event->addNode($node, $node->props(), $id);
            $load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                from: $id,
                to: $url->node()->id(),
                relation: Bridge\Source\Edge\Relation::FRONT_PAGE_PATH,
                field: null,
                langcode: $url->langcode,
                in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
            ));
        }
    }

    /**
     * Adds the facets of the front page, and of the site URLs by base URL.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::front(),
            Bridge\Facet\DrupalFacets::urls($this->urls),
        );
    }
}
