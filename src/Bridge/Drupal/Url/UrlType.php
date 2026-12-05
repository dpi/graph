<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

/**
 * The type of a site URL, stored as the `urlType` of a URL node.
 *
 * The URL is the page of an entity (`/node/12`), or a URL alias (`/about-us`).
 *
 * Any other URL has no type. For example, a redirect source, a route with no
 * entity, or a path that is not a page.
 */
enum UrlType: string
{
    case Canonical = 'canonical';
    case Alias = 'alias';
}
