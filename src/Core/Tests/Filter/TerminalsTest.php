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
use PHPUnit\Framework\TestCase;

final class TerminalsTest extends TestCase
{
    public function testNone(): void
    {
        $terminals = new Filter\Terminals();

        self::assertTrue($terminals->isEmpty());
        self::assertSame([], $terminals->groups);
        self::assertSame([], $terminals->conditions());
        self::assertFalse($terminals->matches(['country' => 'DE']));
    }

    public function testGroup(): void
    {
        $terminals = new Filter\Terminals(Filter\Condition::eq('country', 'DE'), Filter\Condition::eq('closed', true));

        self::assertCount(1, $terminals->groups);
        self::assertTrue($terminals->matches(['country' => 'DE', 'closed' => true]));
        self::assertFalse($terminals->matches(['country' => 'DE']));
    }

    public function testAlternatives(): void
    {
        $de = Filter\Condition::eq('country', 'DE');
        $closed = Filter\Condition::eq('closed', true);
        $terminals = Filter\Terminals::anyOf([$de], [$closed]);

        self::assertSame([[$de], [$closed]], $terminals->groups);
        self::assertSame([$de, $closed], $terminals->conditions());
        self::assertTrue($terminals->matches(['country' => 'DE']));
        self::assertTrue($terminals->matches(['closed' => true]));
        self::assertFalse($terminals->matches(['country' => 'FR']));
    }

    public function testEmptyGroup(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\Terminals::anyOf([Filter\Condition::eq('country', 'DE')], []);
    }

    public function testPassingOnly(): void
    {
        $terminals = Filter\Terminals::ofSelectors(Filter\Selector::ofProps(['type' => 'front']))->passingOnly(Filter\Selector::ofProps(['kind' => 'embedded']));

        self::assertFalse($terminals->isEmpty());
        self::assertFalse($terminals->matches(['kind' => 'embedded', 'type' => 'comment']));
        self::assertTrue($terminals->matches(['kind' => 'record', 'type' => 'post']));
        self::assertTrue($terminals->matches(['type' => 'post']), 'without the property of any pass');
        // a group stops a node, even when a pass also matches the node
        self::assertTrue($terminals->matches(['kind' => 'embedded', 'type' => 'front']));
        self::assertEquals([Filter\Condition::eq('type', 'front'), Filter\Condition::eq('kind', 'embedded')], $terminals->conditions());
    }

    public function testPassingNothing(): void
    {
        $terminals = (new Filter\Terminals())->passingOnly();

        self::assertFalse($terminals->isEmpty());
        self::assertTrue($terminals->matches(['kind' => 'embedded']));
        self::assertTrue($terminals->matches([]));
    }
}
