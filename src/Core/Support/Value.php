<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Support;

/**
 * @internal
 */
final class Value
{
    /**
     * Converts an id or other key to a string. Accepts a string, or an int that
     * a database returned instead of a string.
     */
    public static function string(mixed $value): string
    {
        if (is_string($value) || is_int($value)) {
            return (string) $value;
        }

        throw new \UnexpectedValueException('Expected a string, got ' . get_debug_type($value));
    }

    public static function int(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        throw new \UnexpectedValueException('Expected an integer, got ' . get_debug_type($value));
    }

    public static function number(mixed $value): int|float|null
    {
        if (null === $value || is_int($value) || is_float($value)) {
            return $value;
        }

        throw new \UnexpectedValueException('Expected a number, got ' . get_debug_type($value));
    }

    /**
     * @return array<string,mixed>
     */
    public static function map(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \UnexpectedValueException('Expected a map, got ' . get_debug_type($value));
        }

        $map = [];
        foreach ($value as $key => $item) {
            if (!is_string($key)) {
                throw new \UnexpectedValueException("Expected a map, got the key {$key}");
            }
            $map[$key] = $item;
        }

        return $map;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public static function maps(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \UnexpectedValueException('Expected a list, got ' . get_debug_type($value));
        }

        return array_values(array_map(self::map(...), $value));
    }
}
