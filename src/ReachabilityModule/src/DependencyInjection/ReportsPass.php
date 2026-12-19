<?php

declare(strict_types=1);

namespace Drupal\reachability\DependencyInjection;

use Drupal\graph\Ui\Controller\GraphController;
use Drupal\reachability\Report\Controller\UsedByController;
use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Removes the controller of each disabled report, and registers the Used by controller while the graph UI is enabled.
 *
 * The Used by controller needs the Graph tab controller, which GraphUiPass registers only while the graph UI is enabled.
 * GraphUiPass runs first, at a higher priority.
 *
 * @internal
 */
final class ReportsPass implements CompilerPassInterface {

  public function process(ContainerBuilder $container): void {
    $enabled = $container->getParameter(ReachabilityReport::ENABLED);
    \assert(\is_array($enabled));
    foreach (ReachabilityReport::cases() as $report) {
      if (!\in_array($report->value, $enabled, TRUE)) {
        $container->removeDefinition($report->controller());
      }
    }
    if ($container->hasDefinition(GraphController::class)) {
      $container->register(UsedByController::class, UsedByController::class)->setAutowired(TRUE)->setPublic(TRUE);
    }
  }

}
