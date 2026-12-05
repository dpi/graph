<?php

declare(strict_types=1);

namespace Dpi\Graph\Tests\Fixture;

use Dpi\Graph\Edge;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * A PropsFactoryInterface for DemoData: all node props are CityProps, and all
 * edge props are RoadProps.
 */
final class CityPropsFactory implements Props\PropsFactoryInterface
{
    public function createNodeProps(Node\NodeInterface $node, Props\NodePropsInterface $props): Props\NodePropsInterface
    {
        return CityProps::of($props);
    }

    public function createEdgeProps(Edge\Edge $edge, Props\EdgePropsInterface $props): Props\EdgePropsInterface
    {
        return RoadProps::of($props);
    }
}
