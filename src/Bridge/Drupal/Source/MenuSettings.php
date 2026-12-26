<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

/**
 * The settings of MenuGraphSource for one namespace of a connection.
 *
 * The menu settings say which menus the graph reads. No menu is read when the
 * menu settings have no menus.
 */
final readonly class MenuSettings implements SourceSettingsInterface
{
    /**
     * The ids of the menus to read, such as `main`.
     *
     * @var list<string>
     */
    public array $menus;

    /**
     * @param array<string> $menus
     *   the ids of the menus to read. A menu id that is given twice is kept
     *   once.
     */
    public function __construct(array $menus = [])
    {
        $this->menus = array_unique($menus) |> array_values(...);
    }
}
