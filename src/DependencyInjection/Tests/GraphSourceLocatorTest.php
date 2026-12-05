<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection\Tests;

use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Source;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInjection\GraphSourceLocator::class)]
final class GraphSourceLocatorTest extends TestCase
{
    public function testGet(): void
    {
        $source = new Double\TinySource();
        $locator = new DependencyInjection\GraphSourceLocator([
            'tiny' => static fn (): Double\TinySource => $source,
        ]);

        self::assertSame($source, $locator->get('tiny'));
    }

    public function testNotASource(): void
    {
        $locator = new DependencyInjection\GraphSourceLocator([
            'tiny' => static fn (): \stdClass => new \stdClass(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "tiny" graph source is not a ' . Source\GraphSourceInterface::class);
        $locator->get('tiny');
    }

    public function testNames(): void
    {
        $locator = new DependencyInjection\GraphSourceLocator([
            'tiny' => static fn (): Double\TinySource => new Double\TinySource(),
            'demo' => static fn (): Double\TinySource => new Double\TinySource(),
        ]);

        self::assertSame(['tiny', 'demo'], $locator->names());
    }

    /**
     * A numeric source name is returned as a string.
     */
    public function testNamesNumeric(): void
    {
        // PHP stores the array key '1' as the int 1
        // @phpstan-ignore argument.type
        $locator = new DependencyInjection\GraphSourceLocator([
            '1' => static fn (): Double\TinySource => new Double\TinySource(),
        ]);

        self::assertSame(['1'], $locator->names());
    }
}
