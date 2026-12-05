<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source;

/**
 * A graph source.
 *
 * An optional label and description describe the source in a UI:
 * `#[AsGraphSource(name: 'menus', label: 'Menus', description: '...')]`.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsGraphSource
{
    /**
     * @param string $name
     *   the name for the locator
     * @param string|null $label
     *   a short name for the source data; null to show the name instead
     * @param string|null $description
     *   a description of the source data, in one or two sentences
     */
    public function __construct(
        public string $name,
        public ?string $label = null,
        public ?string $description = null,
    ) {
    }

    /**
     * Reads the attribute from a source object or a source class.
     *
     * @param GraphSourceInterface|class-string<GraphSourceInterface> $source
     *
     * @throws \LogicException
     *   when the class has no AsGraphSource attribute
     */
    public static function of(GraphSourceInterface|string $source): self
    {
        $class = $source instanceof GraphSourceInterface ? $source::class : $source;
        foreach ((new \ReflectionClass($class))->getAttributes(self::class) as $attribute) {
            return $attribute->newInstance();
        }

        throw new \LogicException(sprintf('The graph source %s has no #[%s] attribute naming it', $class, self::class));
    }

    /**
     * The label, or the name when there is no label.
     */
    public function label(): string
    {
        return $this->label ?? $this->name;
    }

    /**
     * Reads the name from a source object or a source class.
     *
     * @param GraphSourceInterface|class-string<GraphSourceInterface> $source
     *
     * @throws \LogicException
     *   when the class has no AsGraphSource attribute
     */
    public static function nameOf(GraphSourceInterface|string $source): string
    {
        return self::of($source)->name;
    }
}
