<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tests\Props;

use Dpi\Graph\Edge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Props\PropsFactory::class)]
final class PropsFactoryTest extends TestCase
{
    public function testDefault(): void
    {
        $factory = new Props\PropsFactory();
        $node = new Node\Node(Id\NodeId::of('LON'));
        $nodeProps = Props\NodeProps::of(['name' => 'London']);
        $edgeProps = Props\EdgeProps::of(['distanceKm' => 380]);

        self::assertSame($nodeProps, $factory->createNodeProps($node, $nodeProps));
        self::assertSame($edgeProps, $factory->createEdgeProps(Edge\Edge::of($node, new Node\Node(Id\NodeId::of('BRU'))), $edgeProps));
    }

    public function testCustomFactory(): void
    {
        $factory = new Tests\Fixture\CityPropsFactory();
        $node = new Node\Node(Id\NodeId::of('LON'));

        $city = $factory->createNodeProps($node, Props\NodeProps::of(['name' => 'London']));
        self::assertInstanceOf(Tests\Fixture\CityProps::class, $city);
        self::assertSame('London', $city->name);
        $road = $factory->createEdgeProps(Edge\Edge::of($node, new Node\Node(Id\NodeId::of('BRU'))), Props\EdgeProps::of(['distanceKm' => 380]));
        self::assertInstanceOf(Tests\Fixture\RoadProps::class, $road);
        self::assertSame(380, $road->distanceKm);
    }
}
