<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * A page of the site at one of the site base URLs (SiteUrls).
 *
 * The page has the absolute URL, the base URL, and the language of the path
 * prefix. The language is EdgeSet::LANGCODE_ALL when there is no prefix. The
 * page also has the URL type, when known.
 */
final readonly class SiteUrl
{
    public function __construct(
        public string $base,
        public string $langcode,
        public string $url,
        public ?UrlType $urlType = null,
    ) {
    }

    public function node(): Bridge\Node\UrlNode
    {
        return new Bridge\Node\UrlNode($this->url, $this->base, $this->urlType);
    }
}
