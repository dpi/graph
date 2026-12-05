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
 * The `linked-remote` feature: links formatted text to other sites.
 *
 * The feature finds what a formatted text field links to or embeds on other
 * sites, in the HTML that the text format outputs (FormattedText). Each URL is
 * a RemoteNode by the canonical URL (RemoteUrls). A URL written differently
 * from the canonical URL is also a VerbatimLinkNode.
 *
 * A URL of this site (SiteUrls) or of a file in the file systems
 * (DrupalFileUrls) is not a URL of another site.
 */
#[AsEntityGraphListener(
    description: 'Links entities to the pages and videos on other sites that their formatted text links to or embeds. A YouTube or Vimeo video is the same graph node as remote media of that video.',
    modules: ['text'],
    extensions: ['dom'],
)]
final class LinkedRemoteListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'linked-remote';

    public function __construct(
        private readonly Bridge\Field\ReferenceMap $references,
        private readonly Source\Remote\RemoteUrls $urls,
        private readonly Bridge\Url\SiteUrls $siteUrls,
        private readonly Bridge\File\DrupalFileUrls $fileUrls,
        private readonly Bridge\Html\FormattedText $formatted,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        foreach ($event->linkedHtml($this->references, $this->formatted) as $linked) {
            foreach (Bridge\Html\HtmlUrls::of($linked->html) as $url) {
                if (null !== $this->siteUrls->parse($url) || null !== $this->fileUrls->uri($url)) {
                    continue;
                }
                $resource = $this->urls->resource($url);
                if (null !== $resource) {
                    $node = Source\Remote\RemoteNode::of($resource);
                    $event->addLink($url, $node, $node->props(), $linked->relation, $linked->field, $linked->langcode, props: $linked->props);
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
