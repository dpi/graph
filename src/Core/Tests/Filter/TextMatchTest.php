<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Filter;

use Dpi\Graph\Filter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextMatchTest extends TestCase
{
    #[DataProvider('cases')]
    public function testMatches(Filter\TextMatch $match, mixed $actual, bool $expected): void
    {
        self::assertSame($expected, $match->matches($actual));
    }

    /**
     * @return iterable<string, array{Filter\TextMatch, mixed, bool}>
     */
    public static function cases(): iterable
    {
        yield 'starts with' => [Filter\TextMatch::startsWith('name', 'Lon'), 'London', true];
        yield 'starts with is case-sensitive' => [Filter\TextMatch::startsWith('name', 'lon'), 'London', false];
        yield 'starts with ignoring case' => [Filter\TextMatch::startsWith('name', 'lon', ignoreCase: true), 'London', true];
        yield 'ignoring Unicode case' => [Filter\TextMatch::contains('name', 'ÜR', ignoreCase: true), 'Zürich', true];
        yield 'ends with' => [Filter\TextMatch::endsWith('name', 'don'), 'London', true];
        yield 'contains' => [Filter\TextMatch::contains('name', 'ndo'), 'London', true];
        yield 'empty text' => [Filter\TextMatch::contains('name', ''), 'London', true];
        yield 'text on a number' => [Filter\TextMatch::startsWith('n', '4'), 42, false];
        yield 'text on a list' => [Filter\TextMatch::contains('tags', 'a'), ['a'], false];
        yield 'text on missing' => [Filter\TextMatch::contains('name', ''), null, false];
    }

    public function testInvalidProperty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\TextMatch::startsWith('a b', 'x');
    }
}
