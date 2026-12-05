<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Block;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * The theme whose block layout the block and menu sources read.
 *
 * The theme is the front-end theme (the site default), the administration
 * theme, or a named theme.
 */
final readonly class Theme
{
    private function __construct(
        private ?string $name,
        private bool $admin,
    ) {
    }

    /**
     * Gets the site default theme, which visitors see.
     */
    public static function front(): self
    {
        return new self(
            name: null,
            admin: false,
        );
    }

    /**
     * Gets the administration theme.
     *
     * When there is no administration theme, gets the default theme, as Drupal
     * does.
     */
    public static function admin(): self
    {
        return new self(
            name: null,
            admin: true,
        );
    }

    public static function named(string $name): self
    {
        return new self(
            name: $name,
            admin: false,
        );
    }

    /**
     * Gets the theme machine name.
     */
    public function resolve(ConfigFactoryInterface $configFactory): string
    {
        if (null !== $this->name) {
            return $this->name;
        }
        $config = $configFactory->get('system.theme');
        $front = $config->get('default');
        $admin = $this->admin ? $config->get('admin') : null;

        return is_string($admin) && '' !== $admin ? $admin : (is_string($front) ? $front : '');
    }
}
