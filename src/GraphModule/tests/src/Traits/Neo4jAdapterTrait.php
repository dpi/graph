<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Dpi\Graph\Adapter\Bridge\Neo4j;
use Dpi\Graph\DependencyInjection;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Registers the Neo4j adapter factory for a kernel test.
 *
 * GraphServiceRegistrar registers an adapter factory only when
 * ContainerBuilder::willBeAvailable() reports the adapter package as available.
 * A package in require-dev of the root package is not available while
 * dpi/graph-drupal is in require, as on drupal.org CI. The registrar keeps a
 * factory definition that already exists, so the test defines the factory
 * before GraphServiceProvider::alter() runs.
 */
trait Neo4jAdapterTrait {

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->setDefinition(Neo4j\Neo4jAdapterFactory::class, (new Definition(Neo4j\Neo4jAdapterFactory::class))
      ->addTag(DependencyInjection\GraphServiceRegistrar::ADAPTER_FACTORY_TAG));
  }

}
