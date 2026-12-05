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
 * A reference field that may reference entities.
 *
 * The field has an edge to each content entity target. Most reference fields
 * reference one entity type, set by the field `target_type` setting. A dynamic
 * entity reference (`dynamic_entity_reference`) may reference several entity
 * types, both content and config. Each item names the entity type in the item
 * `target_type`.
 */
final readonly class ReferenceField
{
    /**
     * @param list<string> $targetEntityTypeIds
     *   the content entity types the field may reference. A dynamic reference
     *   may list several entity types. Other reference fields list one entity
     *   type.
     */
    public function __construct(
        public string $name,
        public array $targetEntityTypeIds,
        public bool $translatable,
        public bool $dynamic = false,
    ) {
    }

    /**
     * Gets the entity type an item references.
     *
     * Returns null when the item leads to nothing for this field. For example,
     * a dynamic reference item that names a config entity type, or any entity
     * type not in `$targetEntityTypeIds`.
     *
     * @param array<mixed> $value
     *   the item values
     */
    public function targetEntityTypeId(array $value): ?string
    {
        if (!$this->dynamic) {
            return $this->targetEntityTypeIds[0] ?? null;
        }
        $type = $value['target_type'] ?? null;

        return is_string($type) && in_array($type, $this->targetEntityTypeIds, true) ? $type : null;
    }
}
