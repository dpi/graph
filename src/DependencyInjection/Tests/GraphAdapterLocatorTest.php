<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests;

use Dpi\Graph\Adapter;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInjection\GraphAdapterLocator::class)]
final class GraphAdapterLocatorTest extends TestCase
{
    public function testGet(): void
    {
        $adapter = new Tests\Double\RecordingAdapter();
        $locator = new DependencyInjection\GraphAdapterLocator([
            'a' => static fn (): Tests\Double\RecordingAdapter => $adapter,
        ]);

        self::assertSame($adapter, $locator->get('a'));
    }

    public function testNotAnAdapter(): void
    {
        $locator = new DependencyInjection\GraphAdapterLocator([
            'a' => static fn (): \stdClass => new \stdClass(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "a" graph connection is not a ' . Adapter\GraphAdapterInterface::class);
        $locator->get('a');
    }

    public function testNames(): void
    {
        $locator = new DependencyInjection\GraphAdapterLocator([
            'a' => static fn (): Tests\Double\RecordingAdapter => new Tests\Double\RecordingAdapter(),
            'b' => static fn (): Tests\Double\RecordingAdapter => new Tests\Double\RecordingAdapter(),
        ]);

        self::assertSame(['a', 'b'], $locator->names());
    }

    /**
     * A numeric connection name is returned as a string.
     */
    public function testNamesNumeric(): void
    {
        // PHP stores the array key '1' as the int 1
        // @phpstan-ignore argument.type
        $locator = new DependencyInjection\GraphAdapterLocator([
            '1' => static fn (): Tests\Double\RecordingAdapter => new Tests\Double\RecordingAdapter(),
        ]);

        self::assertSame(['1'], $locator->names());
    }
}
