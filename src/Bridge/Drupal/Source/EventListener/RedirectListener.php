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
use Drupal\Core\Entity\EntityPublishedInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The `redirect` feature: links redirect source URLs to the destination.
 *
 * The source path of a redirect is a UrlNode at each of the site base URLs. The
 * node has an edge from the redirect, and an edge from the source to the
 * destination (LinkUris) on the same base URL and in the same language.
 *
 * A redirect to a path of the site that the Visitor cannot reach is skipped.
 */
#[AsEntityGraphListener(
    description: 'Links the source URL of each redirect to its destination, on every base URL of the site, so a link to an old URL still leads to the page.',
    modules: ['redirect'],
)]
final class RedirectListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'redirect';

    public function __construct(
        private readonly Bridge\Url\SiteUrls $urls,
        private readonly Bridge\Url\LinkUris $uris,
        private readonly Bridge\Url\Visitor $visitor,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $redirect = $event->entity;
        if ('redirect' !== $redirect->getEntityTypeId() || !$redirect->hasField('redirect_source') || !$redirect->hasField('redirect_redirect')) {
            return;
        }
        $source = $redirect->get('redirect_source')->path;
        $uri = $redirect->get('redirect_redirect')->uri;
        $target = is_string($uri) ? $this->uris->target($uri) : null;
        if (!is_string($source) || '' === trim($source, '/') || (is_string($target) && !$this->visitor->canAccessPath($target))) {
            return;
        }
        $followed = !$redirect instanceof EntityPublishedInterface || $redirect->isPublished();

        foreach ($this->urls->urls($source, $redirect->language()->getId()) as $from) {
            $fromNode = $from->node();
            $event->addNode($fromNode, $fromNode->props());
            $event->addEdge(
                to: $from->node()->id(),
                relation: Bridge\Source\Edge\Relation::REDIRECT_SOURCE,
                field: 'redirect_source',
                langcode: $from->langcode,
            );
            if (null === $target) {
                continue;
            }
            $to = match (true) {
                is_string($target) => $this->urls->on($from->base, $from->langcode, $target)->node(),
                $target instanceof Bridge\Url\SiteUrl => $target->node(),
                default => $target,
            };
            $event->addNode(node: $to, props: $to->props());
            $event->addEdgeBetween(
                from: $from->node()->id(),
                to: $to->id(),
                relation: Bridge\Source\Edge\Relation::REDIRECT,
                field: null,
                langcode: $from->langcode,
                followed: $followed,
            );
        }
    }

    /**
     * Adds the facets of the site URLs by base URL, and of remote media by
     * provider.
     */
    #[AsEventListener]
    public function facets(Bridge\Source\Event\CollectFacetsEvent $event): void
    {
        $event->add(
            Bridge\Facet\DrupalFacets::urls($this->urls),
            Bridge\Facet\DrupalFacets::remote(),
        );
    }
}
