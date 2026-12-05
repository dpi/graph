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
 * A Layout Builder field (`layout_section`, the per-entity layout override).
 *
 * The field has an edge to each section of the layout.
 */
final readonly class LayoutField
{
    public function __construct(
        public string $name,
        public bool $translatable,
    ) {
    }
}
