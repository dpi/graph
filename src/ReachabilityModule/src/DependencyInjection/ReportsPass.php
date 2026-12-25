<?php

declare(strict_types=1);

namespace Drupal\reachability\DependencyInjection;

use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\reachability\Report\Controller\UsedByController;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Report\UrlUses;
use Drupal\reachability\Report\UsedByTable;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Removes the controller of each disabled report, and registers the Used by page while the graph UI is enabled.
 *
 * The Used by table has the rows of the Used by table of the Graph tab (UsageTable), which GraphUiPass registers only
 * while the graph UI is enabled. GraphUiPass runs first, at a higher priority.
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
    if ($container->hasDefinition(UsageTable::class)) {
      $container->register(UrlUses::class, UrlUses::class)->setAutowired(TRUE);
      $container->register(UsedByTable::class, UsedByTable::class)->setAutowired(TRUE);
      $container->register(UsedByController::class, UsedByController::class)->setAutowired(TRUE)->setPublic(TRUE);
    }
  }

}
