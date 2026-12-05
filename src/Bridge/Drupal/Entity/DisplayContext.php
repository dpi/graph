<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Entity;

use Drupal\Core\Entity\Display\EntityDisplayInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;

/**
 * The purpose of an entity display (`displayContext`).
 *
 * A view display shows an entity, with view modes and field formatters. A form
 * display edits an entity, with form modes and field widgets.
 */
enum DisplayContext: string
{
    case View = 'view';
    case Form = 'form';

    public static function of(EntityDisplayInterface $display): self
    {
        return $display instanceof EntityFormDisplayInterface ? self::Form : self::View;
    }

    /**
     * Gets the config entity type of the displays in this context.
     */
    public function displayEntityTypeId(): string
    {
        return 'entity_' . $this->value . '_display';
    }

    /**
     * Gets the plugin type that the displays in this context place on each
     * field.
     */
    public function pluginType(): string
    {
        return match ($this) {
            self::View => 'field.formatter',
            self::Form => 'field.widget',
        };
    }
}
