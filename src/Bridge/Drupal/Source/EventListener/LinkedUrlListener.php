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

use function Safe\parse_url;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links entities to the pages of the site that formatted text links to.
 *
 * The links are read from the HTML that the text format of a formatted text
 * field (ReferenceMap::textFields()) outputs (FormattedText). HtmlUrls finds
 * the URLs. Each internal URL (SiteUrls::parse(): root-relative, or on one of
 * the site base URLs) is an absolute UrlNode, with an edge from the entity
 * (Relation::LINK, with the text field as `field`).
 *
 * The URL leads on to the page when the URL is the page URL, an alias or a
 * redirect source (CanonicalUrlListener, PathAliasListener, RedirectListener).
 * A URL that is none of those is still a URL node.
 *
 * A link to a file in one of the file systems (DrupalFileUrls) is a link to the
 * file (LinkedFileListener), not a URL. A link to another site is not a node.
 *
 * When those features are on, the links of what the entity renders are read the
 * same way: the entity page (RenderedPageListener, Relation::PAGE_LINK), and
 * each view mode (RenderedViewModesListener, Relation::VIEW_MODE_LINK).
 */
#[AsEntityGraphListener(
    description: 'Links entities to the pages on this site that their formatted text links to by absolute URL, following aliases and redirects through to the entity of each page.',
    modules: ['text'],
    extensions: ['dom'],
)]
final class LinkedUrlListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'linked-url';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Bridge\Url\SiteUrls $urls,
        private readonly Bridge\File\DrupalFileUrls $fileUrls,
        private readonly Bridge\Html\FormattedText $formatted,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->linkedHtml($this->references, $this->formatted) as $linked) {
            foreach (Bridge\Html\HtmlUrls::of($linked->html) as $link) {
                if (null !== $this->fileUrls->uri($link)) {
                    continue;
                }
                $url = $this->urls->parse($link);
                $path = null === $url ? null : parse_url($url->url, \PHP_URL_PATH);
                if (null === $url || (is_string($path) && null !== $this->fileUrls->uri($path))) {
                    continue;
                }
                $node = $url->node();
                $event->addNode(node: $node, props: $node->props());
                $event->addEdge(
                    to: $node->id(),
                    relation: $linked->relation,
                    field: $linked->field,
                    langcode: $linked->langcode,
                    props: $linked->props,
                );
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
