<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source;

use function Safe\preg_replace;

use Symfony\Component\Serializer\NameConverter\NameConverterInterface;

/**
 * Converts a property name to and from the hyphen-case key that config stores.
 *
 * For example, the property `chunkSize` is the key `chunk-size`. A name of
 * one word, such as `menus`, is the same as the key.
 */
final class HyphenCaseNameConverter implements NameConverterInterface
{
    /**
     * Gets the config key of a property name.
     *
     * @param array<string, mixed> $context
     */
    public function normalize(string $propertyName, ?string $class = null, ?string $format = null, array $context = []): string
    {
        return preg_replace('/(?<=[a-z0-9])[A-Z]/', '-$0', $propertyName) |> strtolower(...);
    }

    /**
     * Gets the property name of a config key.
     *
     * @param array<string, mixed> $context
     */
    public function denormalize(string $propertyName, ?string $class = null, ?string $format = null, array $context = []): string
    {
        return ucwords($propertyName, '-')
            |> (static fn (string $name): string => str_replace('-', '', $name))
            |> lcfirst(...);
    }
}
