<?php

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
