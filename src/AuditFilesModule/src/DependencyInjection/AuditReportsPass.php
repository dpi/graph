<?php

declare(strict_types=1);

namespace Drupal\auditfiles\DependencyInjection;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\Report as Reports;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Removes the services of disabled reports.
 *
 * The services of each disabled report (AuditReport::services()) are removed, so a disabled report has no service in
 * the container. FileReports gets a locator of the enabled checks, keyed by check. The AuditReport::ENABLED parameter
 * lists the enabled reports (AuditfilesServiceProvider).
 *
 * auditfiles.services.yml defines the report services, and is loaded after the register() of the service provider. So
 * the services are removed in a compiler pass.
 *
 * @internal
 */
final class AuditReportsPass implements CompilerPassInterface {

  public function process(ContainerBuilder $container): void {
    $enabled = $container->getParameter(AuditReport::ENABLED);
    \assert(\is_array($enabled));

    $checks = [];
    foreach (AuditReport::cases() as $report) {
      if (!\in_array($report->value, $enabled, TRUE)) {
        foreach ($report->services() as $id) {
          $container->removeDefinition($id);
        }
      }
      elseif ($report->isCheck()) {
        $checks[$report->value] = new Reference($report->service());
      }
    }

    $container->getDefinition(Reports\FileReports::class)->setArgument('$reports', ServiceLocatorTagPass::register($container, $checks));
  }

}
