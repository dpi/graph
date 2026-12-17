<?php

declare(strict_types=1);

namespace Drupal\reachability;

use Drupal\Core\Config\BootstrapConfigStorageFactory;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\Core\DependencyInjection\ServiceProviderInterface;
use Drupal\reachability\DependencyInjection\ReportsPass;
use Drupal\reachability\DependencyInjection\RunTransportsPass;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Run\ReachabilityRunCommand;
use League\Csv\Writer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the enabled reports, the report export and the run command.
 *
 * The enabled reports (ReachabilityReport::ENABLED) are read from the bootstrap config storage. ReportsPass removes the
 * controller service of each disabled report.
 *
 * The run command is removed unless the run-command setting is TRUE.
 *
 * The report export (ReportExporter) is defined with each format whose library is installed. Without a format, the
 * reports have no export.
 *
 * @internal
 */
final class ReachabilityServiceProvider implements ServiceProviderInterface, ServiceModifierInterface {

  /**
   * The container parameter of whether the run command is available.
   */
  public const RUN_COMMAND = 'reachability.run_command';

  public function register(ContainerBuilder $container): void {
    $container->addCompilerPass(new ReportsPass());
    $container->addCompilerPass(new RunTransportsPass(), priority: RunTransportsPass::PRIORITY);
    self::registerExport($container);
    try {
      $settings = BootstrapConfigStorageFactory::get()->read('reachability.settings');
    }
    catch (\Exception) {
      // No config storage yet (installing).
      $settings = NULL;
    }
    $container->setParameter(ReachabilityReport::ENABLED, ReachabilityReport::enabledBySettings($settings));
    $container->setParameter(self::RUN_COMMAND, \is_array($settings) && ($settings['run-command'] ?? FALSE) === TRUE);
  }

  public function alter(ContainerBuilder $container): void {
    if ($container->getParameter(self::RUN_COMMAND) !== TRUE) {
      $container->removeDefinition(ReachabilityRunCommand::class);
    }
  }

  /**
   * Defines the exporter, the export formats, the export routes and the export controller.
   *
   * Each format is defined when the format library is installed. Without a format, nothing is defined.
   *
   * A library counts as installed when ContainerBuilder::willBeAvailable() returns TRUE, the same check as the Symfony
   * FrameworkBundle. The library class must exist, and Composer must install the library as more than a dev
   * dependency, unless the reachability module is the root project.
   */
  private static function registerExport(ContainerBuilder $container): void {
    $formats = [];
    if (ContainerBuilder::willBeAvailable('league/csv', Writer::class, ['drupal/reachability'])) {
      $formats[] = Export\Csv\CsvFormat::class;
    }
    if (ContainerBuilder::willBeAvailable('phpoffice/phpspreadsheet', Spreadsheet::class, ['drupal/reachability'])) {
      $formats[] = Export\Xlsx\XlsxFormat::class;
    }
    if ($formats === []) {
      return;
    }

    foreach ($formats as $format) {
      $container->register($format, $format)->addTag(Export\ReportExporter::FORMAT_TAG);
    }
    $container->register(Export\ReportExporter::class, Export\ReportExporter::class)->setArguments([new TaggedIteratorArgument(Export\ReportExporter::FORMAT_TAG)]);
    $container->register(Export\ExportRoutes::class, Export\ExportRoutes::class)->setArguments([new Reference(Export\ReportExporter::class)])->addTag('event_subscriber');
    $container->register(Export\Controller\ExportController::class, Export\Controller\ExportController::class)->setAutowired(TRUE)->setPublic(TRUE);
  }

}
