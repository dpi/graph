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
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(DependencyInjection\DefaultConnection::class)]
final class DefaultConnectionTest extends TestCase
{
    /**
     * The named connection is the default; null or blank uses the first.
     */
    public function testAdapter(): void
    {
        $a = new Tests\Double\RecordingAdapter();
        $b = new Tests\Double\RecordingAdapter();
        $connections = new ServiceLocator([
            'a' => static fn (): Tests\Double\RecordingAdapter => $a,
            'b' => static fn (): Tests\Double\RecordingAdapter => $b,
        ]);

        self::assertSame($b, DependencyInjection\DefaultConnection::adapter(' b ', 'a', $connections));
        self::assertSame($a, DependencyInjection\DefaultConnection::adapter(null, 'a', $connections));
        self::assertSame($a, DependencyInjection\DefaultConnection::adapter(' ', 'a', $connections));
    }

    /**
     * The default connection name is trimmed; null or blank uses the first.
     */
    public function testName(): void
    {
        self::assertSame('b', DependencyInjection\DefaultConnection::name(' b ', 'a'));
        self::assertSame('a', DependencyInjection\DefaultConnection::name(null, 'a'));
        self::assertSame('a', DependencyInjection\DefaultConnection::name(' ', 'a'));
    }

    /**
     * An unknown connection name lists the known connection names.
     */
    public function testUnknown(): void
    {
        $connections = new ServiceLocator([
            'a' => static fn (): Tests\Double\RecordingAdapter => new Tests\Double\RecordingAdapter(),
            'b' => static fn (): Tests\Double\RecordingAdapter => new Tests\Double\RecordingAdapter(),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The default graph connection must be one of [a, b], got "c"');
        DependencyInjection\DefaultConnection::adapter('c', 'a', $connections);
    }

    /**
     * A container that cannot list services names only the first connection.
     */
    public function testUnknownPlainContainer(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The default graph connection must be one of [a], got "c"');
        DependencyInjection\DefaultConnection::adapter('c', 'a', new Container());
    }

    public function testNotAnAdapter(): void
    {
        $connections = new ServiceLocator([
            'a' => static fn (): \stdClass => new \stdClass(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The "a" graph connection is not a ' . Adapter\GraphAdapterInterface::class);
        DependencyInjection\DefaultConnection::adapter(null, 'a', $connections);
    }
}
