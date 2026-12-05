<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\EventListener;

use Composer\InstalledVersions;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsEntityGraphListener
{
    /**
     * @param string $description
     *   a sentence for site builders describing what the listener finds
     * @param list<string> $modules
     *   Drupal modules that must be enabled for the listener to run
     * @param list<string> $packages
     *   Composer packages that must be installed for the listener to run
     * @param list<string> $extensions
     *   PHP extensions that must be loaded for the listener to run, named
     *   without the `ext-` prefix
     * @param array<string, string> $integrations
     *   optional Drupal modules that let the listener find more when enabled,
     *   each keyed by module name with the module Composer package as the value
     * @param bool $enabledByDefault
     *   whether a new graph enables the listener
     */
    public function __construct(
        public string $description,
        public array $modules = [],
        public array $packages = [],
        public array $extensions = [],
        public array $integrations = [],
        public bool $enabledByDefault = true,
    ) {
    }

    /**
     * Gets the attribute of a listener class, or null when the class has none.
     *
     * @param class-string $class
     */
    public static function of(string $class): ?self
    {
        foreach ((new \ReflectionClass($class))->getAttributes(self::class) as $attribute) {
            return $attribute->newInstance();
        }

        return null;
    }

    /**
     * Lists what the listener needs that is not installed: package names, and
     * `ext-` extensions.
     *
     * @return list<string>
     *
     * @internal
     */
    public function missing(): array
    {
        return [
            ...array_filter($this->packages, static fn (string $package): bool => !InstalledVersions::isInstalled($package)) |> array_values(...),
            ...array_map(static fn (string $extension): string => 'ext-' . $extension, array_filter($this->extensions, static fn (string $extension): bool => !\extension_loaded($extension)) |> array_values(...)),
        ];
    }

    /**
     * Checks whether a package is installed, such as the package of an integration.
     *
     * @internal
     */
    public static function installed(string $package): bool
    {
        return InstalledVersions::isInstalled($package);
    }
}
