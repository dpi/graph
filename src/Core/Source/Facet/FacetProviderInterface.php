<?php

declare(strict_types=1);

namespace Dpi\Graph\Source\Facet;

/**
 * A source that suggests selectors (Facet) for source nodes, to show in a UI.
 *
 * For example, a UI may offer facets as choices for which nodes to start from
 * or follow. The facets describe what the source can yield, not what a load
 * found.
 */
interface FacetProviderInterface
{
    public function facets(): Facets;
}
