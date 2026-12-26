<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Field;

/**
 * A field whose items each contain one URL.
 *
 * The field is of a type of the YouTube Field module
 * (ReferenceMap::YOUTUBE_TYPE) or of the Iframe module
 * (ReferenceMap::IFRAME_TYPE).
 */
final readonly class UrlField
{
    public function __construct(
        public string $name,
        public bool $translatable,
    ) {
    }
}
