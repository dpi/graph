<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Props;

/**
 * The `bundle` of a node whose type has bundles.
 *
 * The Graph tab offers the bundles as facets (DrupalFacets). For example, the
 * bundle of an entity, the layout of a section, or the base URL of a URL.
 */
trait BundlePropsTrait
{
    /**
     * The bundle, or null for a node without a bundle.
     *
     * For example, a file on disk is listed by the node type alone.
     */
    public ?string $bundle {
        get => $this->string('bundle');
    }
}
