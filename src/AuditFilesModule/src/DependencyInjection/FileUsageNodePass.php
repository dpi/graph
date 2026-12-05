<?php

declare(strict_types=1);

namespace Drupal\auditfiles\DependencyInjection;

use Dpi\Graph\Node;
use Drupal\auditfiles\Node\FileUsageNode;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Adds the file usage node class to the node factory.
 *
 * The node factory of the site is DrupalNodeFactory, from the graph module. FileUsageNode is added with a call to
 * addNodeClass() on the service, so the store reads back the same node class that the file usage source wrote.
 *
 * @internal
 */
final class FileUsageNodePass implements CompilerPassInterface {

  public function process(ContainerBuilder $container): void {
    $container
      ->findDefinition(Node\NodeFactoryInterface::class)
      ->addMethodCall('addNodeClass', [FileUsageNode::class]);
  }

}
