<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Node;

/**
 * The `kind` of a node: standalone, embedded, or a locator.
 *
 * - Standalone: an entity that stands alone.
 * - Embedded: a node that only exists inside another node. For example, a
 *   paragraph, a block content that is not reusable (an inline block of a
 *   Layout Builder section), or a Layout Builder section of an entity layout. A
 *   section is not an entity at all (LayoutSectionNode).
 * - Locator: a node that leads on to what the locator locates, and is not
 *   contained in what leads to the locator. For example, a URL of the site
 *   (UrlNode), a link as written (VerbatimLinkNode), or the front page
 *   (FrontNode).
 */
enum EntityKind: string
{
    case Entity = 'entity';
    case Embedded = 'embedded';
    case Locator = 'locator';
}
