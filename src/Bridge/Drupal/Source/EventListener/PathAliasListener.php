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
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Links the URL aliases of each entity page to the page URL.
 *
 * The aliases are the core `path_alias` entities of the page of each entity
 * (CanonicalPath), however the aliases were made: by hand, or by Pathauto. Each
 * alias is a UrlNode at each of the site base URLs. Each alias has an edge to
 * the page URL on the same base URL and in the same language (Relation::ALIAS).
 * The `langcode` is the alias language, or each language for an alias with no
 * language.
 *
 * The published aliases are looked up once per chunk, only for the paths of the
 * chunk entities (not `/contact`). A page that the Visitor cannot see is
 * skipped, since that page has no URL in the graph
 * (CanonicalUrlListener).
 */
#[AsEntityGraphListener(
    description: "Links each URL alias of an entity, whether set by hand or by Pathauto, to the entity's canonical URL, on every base URL of the site.",
    modules: ['path_alias'],
)]
final class PathAliasListener
{
    /**
     * The feature id that a site uses to turn the listener on or off
     * (EntityGraphListenersPass).
     */
    public const ID = 'path-alias';

    public function __construct(
        private readonly Bridge\Url\SiteUrls $urls,
        private readonly EntityTypeManagerInterface $entityTypeManager,
        private readonly Bridge\Url\Visitor $visitor,
        private readonly Bridge\Entity\EntityIds $ids,
    ) {
    }

    #[AsEventListener(priority: 200)]
    public function collect(Bridge\Source\Event\CollectRevisionEvent $event): void
    {
        $path = Bridge\Url\CanonicalPath::of($event->entity);
        if (null !== $path && $this->visitor->canViewPage($event->entity)) {
            $event->load->defer(new Bridge\Source\Load\PathAliasLookup(
                path: $path,
                origin: $event->from,
            ));
        }
    }

    #[AsEventListener(priority: 200)]
    public function resolve(Bridge\Source\Event\ChunkCollectedEvent $event): void
    {
        // path => the entities whose page has that path
        $origins = [];
        foreach ($event->load->takeDeferred(Bridge\Source\Load\PathAliasLookup::class) as $lookup) {
            $origins[$lookup->path][$lookup->origin->value] = $lookup->origin;
        }
        $paths = array_map(strval(...), array_keys($origins));
        if ([] === $paths || !$this->entityTypeManager->hasDefinition('path_alias')) {
            return;
        }
        $ids = array_values(Bridge\Source\Load\QueryResults::ids($this->ids->query('path_alias')->condition('path', $paths, 'IN')->condition('status', 1)));
        if ([] === $ids) {
            return;
        }

        $storage = $this->entityTypeManager->getStorage('path_alias');
        foreach ($storage->loadMultiple($ids) as $alias) {
            foreach ($this->urls->urls($alias->getAlias(), $alias->language()->getId()) as $from) {
                $to = $this->urls->on($from->base, $from->langcode, $alias->getPath());
                foreach ($origins[$alias->getPath()] ?? [] as $origin) {
                    $fromNode = $from->node();
                    $toNode = $to->node();
                    $event->load->addNode($fromNode, $fromNode->props(), $origin);
                    $event->load->addNode($toNode, $toNode->props(), $origin);
                    $event->load->addEdge(new Bridge\Source\Edge\DrupalEntityReferenceEdge(
                        from: $from->node()->id(),
                        to: $to->node()->id(),
                        relation: Bridge\Source\Edge\Relation::ALIAS,
                        field: null,
                        langcode: $from->langcode,
                        in: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current),
                        origin: $origin,
                    ));
                }
            }
        }
        $storage->resetCache($ids);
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
