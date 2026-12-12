<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Adapter\Storage;

use Dpi\Graph\Adapter;
use Dpi\Graph\Id;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Adapter\Storage\StorageIds::class)]
final class StorageIdsTest extends TestCase
{
    public function testQualify(): void
    {
        $ids = new Adapter\Storage\StorageIds();

        self::assertSame('id:LON', $ids->qualified(Id\NodeId::of('LON')));
        self::assertSame('id:LON', $ids->qualified(Id\NodeId::of('LON', 'id')));
        self::assertSame('uuid:a:b', $ids->qualified(Id\NodeId::of('a:b', 'uuid')));
        self::assertSame('uuid:LON', (new Adapter\Storage\StorageIds('uuid'))->qualified(Id\NodeId::of('LON')));
        self::assertSame(['id:LON', 'uuid:PAR'], $ids->qualifiedList(Id\NodeId::of('LON'), Id\NodeId::of('PAR', 'uuid')));
    }

    /**
     * An id in the adapter id property has no property, the same as callers
     * write the id.
     */
    public function testUnqualify(): void
    {
        $ids = new Adapter\Storage\StorageIds();

        self::assertSame(Id\NodeId::of('LON'), $ids->id('id:LON'));
        self::assertSame(Id\NodeId::of('a:b', 'uuid'), $ids->id('uuid:a:b'));
        self::assertSame(Id\NodeId::of('LON', 'id'), (new Adapter\Storage\StorageIds('uuid'))->id('id:LON'));
        self::assertSame(Id\NodeId::of('LON'), (new Adapter\Storage\StorageIds('uuid'))->id('uuid:LON'));
        self::assertSame(['uuid' => 'a:b'], Adapter\Storage\StorageIds::idProps('uuid:a:b'));
        self::assertSame(['id', ''], Adapter\Storage\StorageIds::split('id:'));
    }

    public function testInvalidQualifiedId(): void
    {
        foreach (['LON', ':LON'] as $string) {
            try {
                Adapter\Storage\StorageIds::split($string);
                self::fail($string);
            } catch (\UnexpectedValueException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testQualifiedIdProperty(): void
    {
        foreach ([static fn (): Adapter\Storage\StorageIds => new Adapter\Storage\StorageIds(Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY), static fn (): string => (new Adapter\Storage\StorageIds())->qualified(Id\NodeId::of('LON', Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY)), static fn (): Adapter\Storage\StorageIds => new Adapter\Storage\StorageIds(''), static fn (): Adapter\Storage\StorageIds => new Adapter\Storage\StorageIds('a:b'), static fn (): string => (new Adapter\Storage\StorageIds())->qualified(Id\NodeId::of('LON', 'a:b'))] as $call) {
            try {
                $call();
                self::fail();
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
