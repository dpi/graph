<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Adapter\Factory;

use Dpi\Graph\Adapter;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GraphAdapterFactoryTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string, 2: list<array{0: string, 1: array<string,mixed>}>}>
     */
    public static function dsns(): iterable
    {
        yield 'none' => ['recording://host/graph?a=1', 'recording://host/graph?a=1', []];
        yield 'alone' => ['recording://host/graph?namespace=staging', 'recording://host/graph', [['withNamespace', ['namespace' => 'staging']]]];
        yield 'among others' => ['recording://host/graph?a=1&namespace=staging&b=2', 'recording://host/graph?a=1&b=2', [['withNamespace', ['namespace' => 'staging']]]];
        yield 'empty' => ['recording://host/graph?namespace=', 'recording://host/graph', []];
        yield 'an id property' => ['recording://host/graph?id_property=uuid&a=1', 'recording://host/graph?a=1', [['withIdProperty', ['property' => 'uuid']]]];
        yield 'both' => ['recording://host/graph?id_property=uuid&namespace=staging', 'recording://host/graph', [['withNamespace', ['namespace' => 'staging']], ['withIdProperty', ['property' => 'uuid']]]];
        yield 'an empty id property' => ['recording://host/graph?id_property=', 'recording://host/graph', []];
    }

    /**
     * ?namespace= sets the adapter namespace, ?id_property= sets the adapter id
     * property, and the adapter factory sees neither option.
     *
     * @param list<array{0: string, 1: array<string,mixed>}> $calls
     */
    #[DataProvider('dsns')]
    public function testNamespace(string $dsn, string $seen, array $calls): void
    {
        $factory = new class implements Adapter\Factory\GraphAdapterFactoryInterface {
            public ?Adapter\Factory\Dsn $seen = null;

            public function create(Adapter\Factory\Dsn $dsn): Tests\Double\RecordingAdapter
            {
                $this->seen = $dsn;

                return new Tests\Double\RecordingAdapter();
            }

            public function supports(Adapter\Factory\Dsn $dsn): bool
            {
                return 'recording' === $dsn->getScheme();
            }
        };
        $adapter = (new Adapter\Factory\GraphAdapterFactory([$factory]))->create(new Adapter\Factory\Dsn($dsn));

        self::assertSame($seen, $factory->seen?->getOriginalDsn());
        self::assertInstanceOf(Tests\Double\RecordingAdapter::class, $adapter);
        self::assertSame($calls, $adapter->calls);
    }

    public function testInvalidNamespace(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]))->create(new Adapter\Factory\Dsn('file:///tmp/graph?namespace=Not-One'));
    }

    public function testMultipleNamespaces(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]))->create(new Adapter\Factory\Dsn('file:///tmp/graph?namespace[]=a&namespace[]=b'));
    }

    public function testIdProperty(): void
    {
        self::assertSame('uuid', (new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]))->create(new Adapter\Factory\Dsn('file:///tmp/graph?id_property=uuid&namespace=staging'))->idProperty());
    }

    public function testInvalidIdProperty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]))->create(new Adapter\Factory\Dsn('file:///tmp/graph?id_property=_qualifiedId'));
    }

    public function testSupports(): void
    {
        $factory = new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]);

        self::assertTrue($factory->supports(new Adapter\Factory\Dsn('file:///tmp/graph')));
        self::assertFalse($factory->supports(new Adapter\Factory\Dsn('none://host')));
    }

    public function testUnsupported(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot pick a graph adapter for the DSN scheme "none"');
        (new Adapter\Factory\GraphAdapterFactory([new Adapter\File\FileAdapterFactory()]))->create(new Adapter\Factory\Dsn('none://host'));
    }

    /**
     * Throws before creating an adapter whose package is not installed.
     */
    public function testMissingPackage(): void
    {
        $factory = new #[Adapter\Factory\AsGraphAdapter('Missing', ['missing'], 'missing://host', packages: ['dpi/missing' => 'Dpi\Graph\Tests\Missing'])] class implements Adapter\Factory\GraphAdapterFactoryInterface {
            public function create(Adapter\Factory\Dsn $dsn): Adapter\GraphAdapterInterface
            {
                throw new \LogicException('Not created');
            }

            public function supports(Adapter\Factory\Dsn $dsn): bool
            {
                return 'missing' === $dsn->getScheme();
            }
        };

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The graph adapter for the DSN scheme "missing" needs dpi/missing, which is not installed');
        (new Adapter\Factory\GraphAdapterFactory([$factory]))->create(new Adapter\Factory\Dsn('missing://host'));
    }
}
