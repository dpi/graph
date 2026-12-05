<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Factory;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsGraphAdapter
{
    /**
     * @param list<string> $schemes
     * @param array<string, string> $packages
     * @param list<string> $extensions
     */
    public function __construct(
        public string $label,
        public array $schemes,
        public string $dsn,
        public array $packages = [],
        public array $extensions = [],
    ) {
    }

    /**
     * Reads the attribute from a factory object or a factory class.
     *
     * @param GraphAdapterFactoryInterface|class-string<GraphAdapterFactoryInterface> $factory
     */
    public static function of(GraphAdapterFactoryInterface|string $factory): ?self
    {
        $class = $factory instanceof GraphAdapterFactoryInterface ? $factory::class : $factory;
        foreach ((new \ReflectionClass($class))->getAttributes(self::class) as $attribute) {
            return $attribute->newInstance();
        }

        return null;
    }

    /**
     * Lists the packages and extensions that the adapter needs but are not installed.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return [
            ...array_keys(array_filter($this->packages, static fn (string $class): bool => !class_exists($class))),
            ...array_map(static fn (string $extension): string => 'ext-' . $extension, array_values(array_filter($this->extensions, static fn (string $extension): bool => !\extension_loaded($extension)))),
        ];
    }
}
