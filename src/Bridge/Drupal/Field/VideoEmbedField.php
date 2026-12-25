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
 * A field of the Video Embed Field module (ReferenceMap::VIDEO_EMBED_TYPE).
 *
 * The `value` of each item is the URL of a video on another site, such as a
 * YouTube or Vimeo video.
 */
final readonly class VideoEmbedField
{
    public function __construct(
        public string $name,
        public bool $translatable,
    ) {
    }
}
