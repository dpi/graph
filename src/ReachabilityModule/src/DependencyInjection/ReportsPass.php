<?php

declare(strict_types=1);

namespace Drupal\reachability\DependencyInjection;

use Drupal\reachability\Report\ReachabilityReport;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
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
  }

}
