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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Filter\Condition::class)]
final class ConditionTest extends TestCase
{
    /**
     * Each factory sets the operator. in() accepts any iterable.
     */
    public function testFactories(): void
    {
        $conditions = [
            Filter\Condition::eq('km', 1),
            Filter\Condition::ne('km', 1),
            Filter\Condition::lt('km', 1),
            Filter\Condition::lte('km', 1),
            Filter\Condition::gt('km', 1),
            Filter\Condition::gte('km', 1),
        ];
        self::assertSame(
            [Filter\Op::Eq, Filter\Op::Ne, Filter\Op::Lt, Filter\Op::Lte, Filter\Op::Gt, Filter\Op::Gte],
            array_map(static fn (Filter\Condition $condition): Filter\Op => $condition->op, $conditions),
        );

        $in = Filter\Condition::in('t', new \ArrayIterator(['x' => 'a', 'y' => 'b']));
        self::assertSame('t', $in->prop);
        self::assertSame(['a', 'b'], $in->value);
    }

    public function testAll(): void
    {
        $conditions = [Filter\Condition::gte('km', 10), Filter\Condition::ne('toll', true)];

        self::assertTrue(Filter\Condition::all([], []));
        self::assertTrue(Filter\Condition::all($conditions, ['km' => 10]));
        self::assertFalse(Filter\Condition::all($conditions, ['km' => 10, 'toll' => true]));
        self::assertFalse(Filter\Condition::all($conditions, []));
    }

    #[DataProvider('cases')]
    public function testMatches(Filter\Condition $condition, mixed $actual, bool $expected): void
    {
        self::assertSame($expected, $condition->matches($actual));
    }

    /**
     * @return iterable<string, array{Filter\Condition, mixed, bool}>
     */
    public static function cases(): iterable
    {
        yield 'eq true' => [Filter\Condition::eq('open', true), true, true];
        yield 'eq false' => [Filter\Condition::eq('open', true), false, false];
        yield 'eq missing' => [Filter\Condition::eq('open', true), null, false];
        yield 'eq is type strict for bool' => [Filter\Condition::eq('open', true), 1, false];
        yield 'eq int vs float' => [Filter\Condition::eq('n', 42), 42.0, true];
        yield 'ne missing passes' => [Filter\Condition::ne('toll', true), null, true];
        yield 'ne same' => [Filter\Condition::ne('toll', true), true, false];
        yield 'ne other' => [Filter\Condition::ne('toll', true), false, true];
        yield 'lt' => [Filter\Condition::lt('km', 60), 42.0, true];
        yield 'lt equal' => [Filter\Condition::lt('km', 60), 60, false];
        yield 'lte equal' => [Filter\Condition::lte('km', 60), 60, true];
        yield 'gt' => [Filter\Condition::gt('km', 60), 72, true];
        yield 'gte' => [Filter\Condition::gte('km', 60), 59, false];
        yield 'lt missing' => [Filter\Condition::lt('km', 60), null, false];
        yield 'lt wrong type' => [Filter\Condition::lt('km', 60), 'abc', false];
        yield 'gt strings' => [Filter\Condition::gt('name', 'M'), 'Paris', true];
        yield 'in hit' => [Filter\Condition::in('t', ['a', 'b']), 'b', true];
        yield 'in miss' => [Filter\Condition::in('t', ['a', 'b']), 'c', false];
        yield 'in missing' => [Filter\Condition::in('t', ['a']), null, false];
    }

    public function testInEmptyList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\Condition::in('t', []);
    }
}
