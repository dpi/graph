<?php

/*
 * This file is part of dpi/graph-dependency-injection.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\DependencyInjection;

use Dpi\Graph\Adapter;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * Sets the node and props factories on each graph connection adapter.
 *
 * GraphServiceRegistrar uses this class as the configurator of every
 * connection adapter. The adapter gets the NodeFactoryInterface service when
 * the adapter implements NodeFactoryAwareInterface, and the
 * PropsFactoryInterface service when the adapter implements
 * PropsFactoryAwareInterface.
 *
 * The check runs after the adapter is built: the adapter class depends on the
 * connection DSN, and the DSN may only be known at runtime (for example, from
 * an environment variable).
 *
 * @internal
 */
final readonly class AdapterConfigurator
{
    public function __construct(
        private Node\NodeFactoryInterface $nodeFactory,
        private Props\PropsFactoryInterface $propsFactory,
    ) {
    }

    public function configure(Adapter\GraphAdapterInterface $adapter): void
    {
        if ($adapter instanceof Adapter\Storage\NodeFactoryAwareInterface) {
            $adapter->setNodeFactory($this->nodeFactory);
        }
        if ($adapter instanceof Adapter\Storage\PropsFactoryAwareInterface) {
            $adapter->setPropsFactory($this->propsFactory);
        }
    }
}
