<?php

declare(strict_types=1);

/**
 * @file
 * Adds the services dpi/graph-drupal registers in code (DrupalServiceRegistrar) to phpstan-drupal's service map.
 */

use Dpi\Graph\Bridge\Drupal\DependencyInjection\DrupalServiceRegistrar;
use mglaman\PHPStanDrupal\Drupal\DrupalServiceDefinition;
use mglaman\PHPStanDrupal\Drupal\ServiceMap;
use Symfony\Component\DependencyInjection\ContainerBuilder;

$container = new ContainerBuilder();
$before = [...array_keys($container->getDefinitions()), ...array_keys($container->getAliases())];
DrupalServiceRegistrar::register($container);

$property = new ReflectionProperty(ServiceMap::class, 'services');
$services = $property->getValue();
foreach ($container->getDefinitions() as $id => $definition) {
  if (!in_array($id, $before, TRUE)) {
    $services[$id] ??= new DrupalServiceDefinition($id, $definition->getClass() ?? $id, $definition->isPublic());
  }
}
foreach ($container->getAliases() as $id => $alias) {
  if (!in_array($id, $before, TRUE)) {
    $services[$id] ??= new DrupalServiceDefinition($id, $container->findDefinition((string) $alias)->getClass(), $alias->isPublic(), (string) $alias);
  }
}
$property->setValue(NULL, $services);
