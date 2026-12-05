<?php

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Field;

/**
 * A link field (a LinkItemInterface, such as the core `link` field).
 *
 * The `uri` of each item is a page of this site or of another site.
 */
final readonly class LinkField
{
    public function __construct(
        public string $name,
        public bool $translatable,
    ) {
    }
}
