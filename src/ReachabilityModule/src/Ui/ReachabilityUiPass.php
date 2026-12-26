<?php

declare(strict_types=1);

namespace Drupal\reachability\Ui;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\reachability\Export;
use Drupal\reachability\ReachabilityServiceProvider;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\EntityNodeConverter;
use Drupal\reachability\Routing\HistoryRoutes;
use Drupal\reachability\Routing\ReportRouteEnhancer;
use Drupal\reachability\Routing\ReportRoutes;
use Drupal\reachability\Routing\ReportUrlValueResolver;
use Drupal\reachability\Routing\UrlFilterValueResolver;
use Drupal\reachability\Ui\Hook\EntityTabs;
use Drupal\reachability\Ui\Hook\MediaOperations;
use Drupal\reachability\Ui\Hook\ReportLinks;
use Drupal\reachability\Ui\Hook\TabStatus;
use League\Csv\Writer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Removes the UI services when the UI is disabled, and registers the rest of the UI when the UI is enabled.
 *
 * The UI is the reports, the report export, the history of a URL, and the Reachability tabs and operations. The
 * reachability.ui parameter decides whether the UI is enabled, and is resolved here from the parameter or from config.
 *
 * With the UI enabled, the UI hooks, the theme objects, the export and the Used by page are registered, and the
 * controller of each disabled report is removed. With the UI disabled, none of the UI services, hooks or theme objects
 * are in the container.
 *
 * @internal
 */
final readonly class ReachabilityUiPass implements CompilerPassInterface {

  /**
   * The container parameter of whether the UI is enabled.
   */
  public const PARAMETER = 'reachability.ui';

  /**
   * The container parameter of whether the reachability.ui parameter disabled the UI, not the settings.
   */
  public const SET_BY_PARAMETER = 'reachability.ui_set_by_parameter';

  /**
   * The UI services of reachability.services.yml, which are removed when the UI is disabled.
   */
  private const SERVICES = [
    Reports\EnabledReports::class,
    Reports\UrlReport::class,
    Reports\UrlReportTable::class,
    Reports\UrlHistories::class,
    Reports\UrlHistoryView::class,
    Reports\EntityUrls::class,
    Reports\Controller\LinksController::class,
    Reports\Controller\MediaController::class,
    Reports\Controller\UrlHistoryController::class,
    Reports\Controller\MediaHistoryController::class,
    Reports\Controller\GraphNodeHistoryController::class,
    Reports\Controller\EntityReachabilityController::class,
    ReportRoutes::class,
    HistoryRoutes::class,
    ReportRouteEnhancer::class,
    EntityNodeConverter::class,
    UrlFilterValueResolver::class,
    ReportUrlValueResolver::class,
    ...self::HOOKS,
  ];

  /**
   * The UI hook classes.
   */
  private const HOOKS = [
    EntityTabs::class,
    MediaOperations::class,
    ReportLinks::class,
    TabStatus::class,
  ];

  private function __construct(
    private bool $hooks,
  ) {
  }

  /**
   * Creates the step that removes or registers the UI services and theme objects.
   */
  public static function services(): self {
    return new self(hooks: FALSE);
  }

  /**
   * Creates the step that registers the UI hooks.
   */
  public static function hooks(): self {
    return new self(hooks: TRUE);
  }

  public function process(ContainerBuilder $container): void {
    if (!$this->hooks) {
      self::resolve($container);
    }
    $enabled = $container->getParameter(self::PARAMETER) !== FALSE;

    if ($this->hooks) {
      if ($enabled) {
        $this->registerHooks($container);
      }
      return;
    }

    if (!$enabled) {
      foreach (self::SERVICES as $id) {
        $container->removeDefinition($id);
      }
      return;
    }

    self::registerReports($container);
    self::registerExport($container);
    self::addValueResolvers($container);

    $lists = $container->hasParameter('pinto.lists') ? $container->getParameter('pinto.lists') : [];
    $container->setParameter('pinto.lists', [...(\is_array($lists) ? $lists : []), Pinto\ReachabilityList::class]);
  }

  /**
   * Resolves whether the UI is enabled, and sets reachability.ui and reachability.ui_set_by_parameter.
   *
   * The UI is disabled when the site services.yml sets reachability.ui to FALSE. Otherwise reachability.ui is TRUE, the
   * default in reachability.services.yml, and the choice on the settings page (reachability.settings ui) decides. The
   * UI is enabled unless disabled there. reachability.ui_set_by_parameter is TRUE when the parameter disabled the UI.
   */
  private static function resolve(ContainerBuilder $container): void {
    $setByParameter = $container->hasParameter(self::PARAMETER) && $container->getParameter(self::PARAMETER) === FALSE;
    $container->setParameter(self::PARAMETER, !$setByParameter && ReachabilityServiceProvider::fromConfig('ui') !== FALSE);
    $container->setParameter(self::SET_BY_PARAMETER, $setByParameter);
  }

  /**
   * Removes the controller of each disabled report, and registers the Used by page while the graph UI is enabled.
   *
   * The Used by table has the rows of the Used by table of the Graph tab (UsageTable). GraphUiPass registers
   * UsageTable only while the graph UI is enabled, and runs first, at a higher priority.
   */
  private static function registerReports(ContainerBuilder $container): void {
    $enabled = $container->getParameter(Reports\ReachabilityReport::ENABLED);
    \assert(\is_array($enabled));
    foreach (Reports\ReachabilityReport::cases() as $report) {
      if (!\in_array($report->value, $enabled, TRUE)) {
        $container->removeDefinition($report->controller());
      }
    }
    if ($container->hasDefinition(UsageTable::class)) {
      $container->register(Reports\UrlUses::class, Reports\UrlUses::class)->setAutowired(TRUE);
      $container->register(Reports\UsedByTable::class, Reports\UsedByTable::class)->setAutowired(TRUE);
      $container->register(Reports\Controller\UsedByController::class, Reports\Controller\UsedByController::class)->setAutowired(TRUE);
    }
  }

  /**
   * Defines the exporter, the export formats, the format converter, the export routes and the export controller.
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
    $container->register(Export\FormatConverter::class, Export\FormatConverter::class)->setArguments([new Reference(Export\ReportExporter::class)])->addTag('paramconverter');
    $container->register(Export\ExportRoutes::class, Export\ExportRoutes::class)->setArguments([new Reference(Export\ReportExporter::class)])->addTag('event_subscriber');
    $container->register(Export\Controller\ExportController::class, Export\Controller\ExportController::class)->setAutowired(TRUE);
  }

  /**
   * Adds the resolvers of the report filter and of the URL of a report to the argument resolver of the site.
   *
   * The resolvers are a list in the second argument of the argument resolver (`core.services.yml`). The two resolvers
   * are added before the resolver of default values, so a filter parameter with a default gets the filter of the
   * request.
   */
  private static function addValueResolvers(ContainerBuilder $container): void {
    if (!$container->hasDefinition('http_kernel.controller.argument_resolver')) {
      return;
    }
    $definition = $container->getDefinition('http_kernel.controller.argument_resolver');
    $resolvers = $definition->getArgument(1);
    if (!\is_array($resolvers)) {
      return;
    }
    $resolvers = \array_values($resolvers);
    $default = \array_find_key($resolvers, static fn(mixed $resolver): bool => $resolver instanceof Reference && (string) $resolver === 'argument_resolver.default');
    \array_splice($resolvers, $default ?? \count($resolvers), 0, [new Reference(UrlFilterValueResolver::class), new Reference(ReportUrlValueResolver::class)]);
    $definition->setArgument(1, $resolvers);
  }

  /**
   * Adds each #[Hook] method of the UI hook classes to the hooks HookCollectorPass collected for the module.
   */
  private function registerHooks(ContainerBuilder $container): void {
    $hookData = $container->getParameter('.hook_data');
    \assert(\is_array($hookData));
    foreach (self::HOOKS as $class) {
      foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
        foreach ($method->getAttributes(Hook::class) as $attribute) {
          $hook = $attribute->newInstance();
          $hookData['hook_list'][$hook->hook][$class . '::' . ($hook->method !== '' ? $hook->method : $method->getName())] = 'reachability';
        }
      }
    }
    $container->setParameter('.hook_data', $hookData);
  }

}
