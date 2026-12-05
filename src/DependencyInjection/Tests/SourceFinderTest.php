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
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(DependencyInjection\SourceFinder::class)]
final class SourceFinderTest extends TestCase
{
    public function testFind(): void
    {
        $source = new Double\TinySource();
        $sources = new ServiceLocator([
            'tiny' => static fn (): Double\TinySource => $source,
        ]);

        self::assertSame($source, DependencyInjection\SourceFinder::find($sources, 'tiny'));
    }

    /**
     * An unknown source name lists the known source names.
     */
    public function testUnknown(): void
    {
        $sources = new ServiceLocator([
            'tiny' => static fn (): Double\TinySource => new Double\TinySource(),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The graph source must be one of [tiny], got "huge"');
        DependencyInjection\SourceFinder::find($sources, 'huge');
    }

    /**
     * A name that is not a string reports the name type.
     */
    public function testNotAString(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The graph source must be one of [?], got "null"');
        DependencyInjection\SourceFinder::find(new Container(), null);
    }

    /**
     * A name that is not a string lists the known source names.
     */
    public function testNotAStringKnown(): void
    {
        $sources = new ServiceLocator([
            'tiny' => static fn (): Double\TinySource => new Double\TinySource(),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The graph source must be one of [tiny], got "int"');
        DependencyInjection\SourceFinder::find($sources, 1);
    }

    public function testNotASource(): void
    {
        $sources = new ServiceLocator([
            'tiny' => static fn (): \stdClass => new \stdClass(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "tiny" graph source is not a ' . Source\GraphSourceInterface::class);
        DependencyInjection\SourceFinder::find($sources, 'tiny');
    }

    /**
     * A known source name passes without building the source.
     */
    public function testCheck(): void
    {
        $sources = new ServiceLocator([
            'tiny' => static fn (): never => throw new \LogicException('built'),
        ]);

        self::assertSame('tiny', DependencyInjection\SourceFinder::check($sources, 'tiny'));
    }

    public function testCheckUnknown(): void
    {
        $sources = new ServiceLocator([
            'tiny' => static fn (): Double\TinySource => new Double\TinySource(),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The graph source must be one of [tiny], got "huge"');
        DependencyInjection\SourceFinder::check($sources, 'huge');
    }
}
