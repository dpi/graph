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
use Dpi\Graph\Props;
use PHPUnit\Framework\TestCase;

final class SelectorTest extends TestCase
{
    public function testMatches(): void
    {
        $selector = Filter\Selector::ofProps(['type' => 'post', 'category' => 'news']);

        self::assertTrue($selector->matches(['type' => 'post', 'category' => 'news', 'id' => 1]));
        self::assertFalse($selector->matches(['type' => 'post', 'category' => 'review']));
        self::assertFalse($selector->matches(['type' => 'post']));
        self::assertEquals([Filter\Condition::eq('type', 'post'), Filter\Condition::eq('category', 'news')], $selector->conditions());
    }

    public function testPropsObject(): void
    {
        $props = Props\NodeProps::of(['type' => 'post', 'category' => 'news']);

        self::assertTrue(Filter\Selector::ofProps(['type' => 'post', 'category' => 'news'])->matches($props));
        self::assertFalse(Filter\Selector::ofProps(['type' => 'file'])->matches($props));
        self::assertTrue(Filter\Selector::any([Filter\Selector::ofProps(['type' => 'file']), Filter\Selector::ofProps(['category' => 'news'])], $props));
        self::assertSame(['type' => 'post', 'category' => 'news'], Filter\Selector::ofProps($props)->props->toArray());
    }

    public function testStrictTypes(): void
    {
        $selector = Filter\Selector::ofProps(['closed' => true]);

        self::assertTrue($selector->matches(['closed' => true]));
        self::assertFalse($selector->matches(['closed' => '1']));
        self::assertFalse($selector->matches(['closed' => 1]));
        self::assertFalse(Filter\Selector::ofProps(['id' => '1'])->matches(['id' => 1]));
    }

    public function testAny(): void
    {
        $selectors = [Filter\Selector::ofProps(['type' => 'post']), Filter\Selector::ofProps(['type' => 'file', 'category' => 'image'])];

        self::assertTrue(Filter\Selector::any($selectors, ['type' => 'file', 'category' => 'image']));
        self::assertFalse(Filter\Selector::any($selectors, ['type' => 'file', 'category' => 'video']));
        self::assertFalse(Filter\Selector::any([], ['type' => 'post']));
    }

    public function testEquals(): void
    {
        self::assertTrue(Filter\Selector::ofProps(['type' => 'post', 'category' => 'review'])->equals(Filter\Selector::ofProps(['category' => 'review', 'type' => 'post'])));
        self::assertFalse(Filter\Selector::ofProps(['id' => 1])->equals(Filter\Selector::ofProps(['id' => '1'])));
    }

    public function testEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\Selector::ofProps([]);
    }

    public function testInvalidPropertyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\Selector::ofProps(['not valid' => 'x']);
    }

    public function testNonScalarValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Filter\Selector::ofProps(['type' => ['post']]);
    }

    public function testTerminals(): void
    {
        $terminals = Filter\Terminals::ofSelectors(Filter\Selector::ofProps(['type' => 'post']), Filter\Selector::ofProps(['type' => 'file', 'category' => 'image']));

        self::assertCount(2, $terminals->groups);
        self::assertTrue($terminals->matches(['type' => 'post']));
        self::assertTrue($terminals->matches(['type' => 'file', 'category' => 'image']));
        self::assertFalse($terminals->matches(['type' => 'file']));
        self::assertTrue(Filter\Terminals::ofSelectors()->isEmpty());
    }
}
