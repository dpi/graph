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
use Dpi\Graph\Adapter\Bridge\Falkor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Adapter\Factory\AsGraphAdapter::class)]
final class AsGraphAdapterTest extends TestCase
{
    /**
     * The attribute on a factory describes the factory.
     */
    public function testAttribute(): void
    {
        $type = Adapter\Factory\AsGraphAdapter::of(Falkor\FalkorAdapterFactory::class);

        self::assertNotNull($type);
        self::assertSame('FalkorDB', $type->label);
        self::assertSame(['falkordb'], $type->schemes);
        self::assertEquals($type, Adapter\Factory\AsGraphAdapter::of(new Falkor\FalkorAdapterFactory()));
    }

    /**
     * A factory without the attribute is not described.
     */
    public function testNoAttribute(): void
    {
        self::assertNull(Adapter\Factory\AsGraphAdapter::of(new class implements Adapter\Factory\GraphAdapterFactoryInterface {
            public function create(Adapter\Factory\Dsn $dsn): Adapter\GraphAdapterInterface
            {
                throw new \LogicException('Not built');
            }

            public function supports(Adapter\Factory\Dsn $dsn): bool
            {
                return false;
            }
        }));
    }

    /**
     * What is missing is listed.
     */
    public function testMissing(): void
    {
        $type = new Adapter\Factory\AsGraphAdapter('Test', ['test'], 'test://', packages: ['acme/present' => self::class, 'acme/absent' => 'Acme\Absent'], extensions: ['json', 'not_an_extension']);

        self::assertSame(['acme/absent', 'ext-not_an_extension'], $type->missing());
        self::assertSame([], (new Adapter\Factory\AsGraphAdapter('Files', ['file'], 'file:///'))->missing());
    }
}
