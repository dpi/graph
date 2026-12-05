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
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Tests;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DependencyInjection\AdapterConfigurator::class)]
final class AdapterConfiguratorTest extends TestCase
{
    /**
     * A factory-aware adapter gets the node and props factories.
     */
    public function testConfigure(): void
    {
        $adapter = new Adapter\File\FileAdapter(sys_get_temp_dir() . '/graph-configurator-test');
        self::configurator()->configure($adapter);

        $adapter->upsertNode(Id\NodeId::of('a'), Props\NodeProps::of(['name' => 'A']));
        $node = $adapter->loadNode(Id\NodeId::of('a'));
        self::assertNotNull($node);
        self::assertSame('app:a', $node->node->id()->value);
        self::assertInstanceOf(Tests\Fixture\CityProps::class, $node->props);
    }

    /**
     * An adapter that is not factory-aware is left unchanged.
     */
    public function testNotFactoryAware(): void
    {
        $adapter = new Tests\Double\RecordingAdapter();
        self::configurator()->configure($adapter);

        self::assertSame([], $adapter->calls);
    }

    /**
     * An adapter that takes only a node factory gets only the node factory.
     */
    public function testNodeFactoryOnly(): void
    {
        $adapter = self::createMock(Adapter\Storage\NodeFactoryAwareInterface::class);
        $adapter->expects(self::once())->method('setNodeFactory');
        self::configurator()->configure($adapter);
    }

    /**
     * An adapter that takes only a props factory gets only the props factory.
     */
    public function testPropsFactoryOnly(): void
    {
        $adapter = self::createMock(Adapter\Storage\PropsFactoryAwareInterface::class);
        $adapter->expects(self::once())->method('setPropsFactory')->with(self::isInstanceOf(Tests\Fixture\CityPropsFactory::class));
        self::configurator()->configure($adapter);
    }

    private static function configurator(): DependencyInjection\AdapterConfigurator
    {
        return new DependencyInjection\AdapterConfigurator(
            nodeFactory: new class implements Node\NodeFactoryInterface {
                public function create(Id\NodeId $id, Props\NodePropsInterface $props): Node\NodeWithProps
                {
                    return new Node\NodeWithProps(new Node\Node(Id\NodeId::of('app:' . $id->value)), $props);
                }
            },
            propsFactory: new Tests\Fixture\CityPropsFactory(),
        );
    }
}
