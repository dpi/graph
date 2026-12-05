<?php

/*
 * This file is part of dpi/graph-bundle.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bundle\GraphBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle as BaseBundle;

/**
 * Registers the `graph:` config and the graph services.
 *
 * Adds GraphExtension for the config, and GraphServicesPass for
 * GraphStoreInterface, one adapter per connection, the sources and the graph
 * commands.
 */
final class GraphBundle extends BaseBundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new DependencyInjection\GraphServicesPass());
    }

    public function getContainerExtension(): ExtensionInterface
    {
        return new DependencyInjection\GraphExtension();
    }
}
