<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Support;

use Dpi\Graph\Support;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Support\Value::class)]
final class ValueTest extends TestCase
{
    public function testValues(): void
    {
        self::assertSame('a', Support\Value::string('a'));
        self::assertSame('5', Support\Value::string(5));
        self::assertSame(5, Support\Value::int(5));
        self::assertSame(5, Support\Value::int('5'));
        self::assertNull(Support\Value::number(null));
        self::assertSame(5, Support\Value::number(5));
        self::assertSame(1.5, Support\Value::number(1.5));
        self::assertSame(['a' => 1], Support\Value::map(['a' => 1]));
        self::assertSame([['a' => 1], ['b' => 2]], Support\Value::maps(['x' => ['a' => 1], 'y' => ['b' => 2]]));
    }

    /**
     * @return iterable<string, array{0: callable(mixed): mixed, 1: mixed}>
     */
    public static function invalid(): iterable
    {
        yield 'string from a float' => [Support\Value::string(...), 1.5];
        yield 'int from a float' => [Support\Value::int(...), 1.5];
        yield 'int from a non-numeric string' => [Support\Value::int(...), 'five'];
        yield 'number from a string' => [Support\Value::number(...), '5'];
        yield 'map from a string' => [Support\Value::map(...), 'a'];
        yield 'map with an int key' => [Support\Value::map(...), ['a']];
        yield 'maps from a string' => [Support\Value::maps(...), 'a'];
        yield 'maps with a list item' => [Support\Value::maps(...), [['a']]];
    }

    /**
     * @param callable(mixed): mixed $convert
     */
    #[DataProvider('invalid')]
    public function testInvalid(callable $convert, mixed $value): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $convert($value);
    }
}
