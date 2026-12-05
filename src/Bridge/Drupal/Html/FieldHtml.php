<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Html;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * HTML of a formatted text field, in one language.
 *
 * The HTML is as written, or the text format output, depending on where the
 * HTML is read (CollectRevisionEvent::textHtml(), linkedHtml()).
 */
final readonly class FieldHtml
{
    /**
     * @param string $langcode
     *   the language that reads the field, or EdgeSet::LANGCODE_ALL for a field
     *   that is not translatable
     */
    public function __construct(
        public Bridge\Field\TextField $field,
        public string $langcode,
        public string $html,
    ) {
    }
}
