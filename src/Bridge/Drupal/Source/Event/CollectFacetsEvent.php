<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Event;

use Dpi\Graph\Source;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Collects the facets of the entity source (EntityGraphSource::facets()).
 *
 * Each listener adds a facet of the nodes other than entities that the listener
 * adds to the graph. For example, Layout Builder sections, the site URLs or
 * remote media. A UI then offers selectors of only what the enabled listeners
 * can add (DrupalFacets).
 *
 * Two listeners may add the same facet, such as the site URLs. The facets are
 * merged by selector where the facets are read.
 */
final class CollectFacetsEvent extends Event
{
    private Source\Facet\Facets $facets;

    public function __construct()
    {
        $this->facets = new Source\Facet\Facets();
    }

    /**
     * Adds facets of the nodes that a listener adds.
     */
    public function add(Source\Facet\Facet ...$facets): void
    {
        $this->facets = $this->facets->with(...$facets);
    }

    /**
     * Gets the facets, in the order added.
     */
    public function facets(): Source\Facet\Facets
    {
        return $this->facets;
    }
}
