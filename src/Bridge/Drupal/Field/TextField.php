<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Field;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * A formatted text field, whose HTML may link to files on disk.
 *
 * The field is a TextItemBase: `text`, `text_long` or `text_with_summary`. The
 * field has an edge to each file.
 */
final readonly class TextField
{
    /**
     * @param list<string> $properties
     *   the item properties that contain HTML: `value`, and `summary` when the
     *   field type has one
     */
    public function __construct(
        public string $name,
        public bool $translatable,
        public array $properties,
    ) {
    }

    /**
     * Gets the HTML of a field of an entity as written, in every item and
     * property.
     *
     * The embeds are read from this HTML. The URLs are read from the text
     * format output instead (Html\FormattedText).
     *
     * @return \Generator<string>
     */
    public function html(ContentEntityInterface $entity): \Generator
    {
        foreach ($entity->get($this->name) as $item) {
            foreach ($this->properties as $property) {
                $html = $item->get($property)->getValue();
                if (is_string($html)) {
                    yield $html;
                }
            }
        }
    }
}
