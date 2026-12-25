<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\DependencyInjection\AuditReportsPass;
use Drupal\auditfiles\DependencyInjection\FileUsageNodePass;
use Drupal\auditfiles\Plugin\Menu\LocalAction\AuditedGraphLocalAction;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Config\BootstrapConfigStorageFactory;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceModifierInterface;
use Drupal\Core\DependencyInjection\ServiceProviderInterface;
use Drupal\Core\Url;
use League\Csv\Writer;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the audited graph, the enabled reports and the report export.
 *
 * The container gets these services and parameters, read from the bootstrap config storage:
 * - the audited graph (AuditedGraph::PARAMETER) and the audited graph store (AuditedGraph::STORE).
 * - the URL of the Edit graph action (AuditedGraphLocalAction::URL).
 * - the enabled reports (AuditReport::ENABLED). AuditReportsPass removes the services of each disabled report.
 *
 * FileUsageNodePass adds the node class of the file usage source to the node factory of the site.
 *
 * The report export (ReportExporter) is defined with each format whose library is installed. Without a format, the
 * reports have no export.
 *
 * The argument resolver of the site resolves the report filters of a controller (QueryFilterValueResolver).
 *
 * @internal
 */
final class AuditfilesServiceProvider implements ServiceProviderInterface, ServiceModifierInterface {

  public function register(ContainerBuilder $container): void {
    $container->addCompilerPass(new FileUsageNodePass());
    $container->addCompilerPass(new AuditReportsPass());
    self::registerExport($container);
    try {
      $storage = BootstrapConfigStorageFactory::get();
      $graph = self::fromStorage($storage);
      $settings = $storage->read('auditfiles.settings');
    }
    catch (\Exception) {
      // No config storage yet (installing).
      $graph = NULL;
      $settings = NULL;
    }
    $container->setParameter(AuditedGraph::PARAMETER, $graph);
    $container->setParameter(AuditReport::ENABLED, AuditReport::enabledBySettings($settings));

    // Without an audited graph, the Edit graph action links to the Graphs page, and the reports read the store of the
    // default connection.
    if ($graph === NULL) {
      $container->setDefinition(AuditedGraphLocalAction::URL, (new Definition(Url::class, ['entity.graph.collection']))->setPublic(TRUE));
      $container->setAlias(AuditedGraph::STORE, GraphStoreInterface::class)->setPublic(TRUE);
      return;
    }
    $container->setDefinition(AuditedGraphLocalAction::URL, (new Definition(Url::class, ['entity.graph.edit_form', ['graph' => $graph['id']]]))->setPublic(TRUE));
    // The adapter of the audited graph connection, from the adapter locator. When the graph has a namespace, the
    // adapter is in that namespace, and keeps the node and props factories.
    $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
      ->setFactory([new Reference(DependencyInjection\GraphServiceRegistrar::ADAPTERS), 'get'])
      ->setArguments([$graph['connection']]);
    if ($graph['namespace'] !== NULL) {
      $adapter = (new Definition(Adapter\GraphAdapterInterface::class))
        ->setFactory([$adapter, 'withNamespace'])
        ->setArguments([$graph['namespace']]);
    }
    $container->setDefinition(AuditedGraph::STORE, (new Definition(AdapterGraphStore::class, [$adapter, $graph['connection']]))->setPublic(TRUE));
  }

  /**
   * Adds the resolver of report filters to the argument resolver of the site.
   *
   * The resolvers are a list in the second argument of the argument resolver (`core.services.yml`). The resolver of
   * report filters is added before the resolver of default values, so a filter parameter with a default gets the filter
   * of the request.
   */
  public function alter(ContainerBuilder $container): void {
    $definition = $container->getDefinition('http_kernel.controller.argument_resolver');
    $resolvers = $definition->getArgument(1);
    if (!\is_array($resolvers)) {
      return;
    }
    $resolvers = \array_values($resolvers);
    $default = \array_find_key($resolvers, static fn(mixed $resolver): bool => $resolver instanceof Reference && (string) $resolver === 'argument_resolver.default');
    \array_splice($resolvers, $default ?? \count($resolvers), 0, [new Reference(Reports\Controller\QueryFilterValueResolver::class)]);
    $definition->setArgument(1, $resolvers);
  }

  /**
   * Defines the exporter, the export formats, the converters of the export routes, the export routes and the export
   * controller.
   *
   * Each format is defined when the format library is installed. Without a format, nothing is defined.
   *
   * A library counts as installed when ContainerBuilder::willBeAvailable() returns TRUE, the same check as the Symfony
   * FrameworkBundle. The library class must exist, and Composer must install the library as more than a dev
   * dependency, unless the auditfiles module is the root project.
   */
  private static function registerExport(ContainerBuilder $container): void {
    $formats = [];
    if (ContainerBuilder::willBeAvailable('league/csv', Writer::class, ['drupal/auditfiles'])) {
      $formats[] = Export\Csv\CsvFormat::class;
    }
    if (ContainerBuilder::willBeAvailable('phpoffice/phpspreadsheet', Spreadsheet::class, ['drupal/auditfiles'])) {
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
    $container->register(Export\ReportControllerConverter::class, Export\ReportControllerConverter::class)->setArguments([new Reference('class_resolver')])->addTag('paramconverter');
    $container->register(Export\ExportRoutes::class, Export\ExportRoutes::class)->setArguments([new Reference(Export\ReportExporter::class)])->addTag('event_subscriber');
    $container->register(Export\Controller\ExportController::class, Export\Controller\ExportController::class)->setAutowired(TRUE);
  }

  /**
   * Reads the audited graph from a config storage.
   *
   * The container is built with the audited graph.
   *
   * @param \Drupal\Core\Config\StorageInterface $storage
   *   The config storage, such as the bootstrap config storage while the container is built.
   *
   * @return array{id: string, connection: string, namespace: ?string, sources: list<string>}|null
   *   The audited graph. NULL when there is no audited graph, the graph config was deleted, or there is no config yet
   *   (while installing).
   */
  public static function fromStorage(StorageInterface $storage): ?array {
    try {
      $id = self::graphId($storage->read('auditfiles.settings'), 'graph') ?? self::graphId($storage->read('graph.settings'), 'default-graph');
      $graph = $id === NULL ? NULL : $storage->read('graph.graph.' . $id);
    }
    catch (\Exception) {
      return NULL;
    }
    if ($id === NULL || !\is_array($graph) || !\is_string($graph['connection'] ?? NULL) || $graph['connection'] === '') {
      return NULL;
    }

    return [
      'id' => $id,
      'connection' => $graph['connection'],
      'namespace' => \is_string($graph['namespace'] ?? NULL) && $graph['namespace'] !== '' ? $graph['namespace'] : NULL,
      'sources' => \is_array($graph['sources'] ?? NULL) ? \array_filter($graph['sources'], 'is_string') |> \array_values(...) : [],
    ];
  }

  /**
   * Gets a graph id from a config key, or NULL when the key has no graph id.
   *
   * @param mixed $config
   *   The config, as read from the storage.
   * @param string $key
   *   The config key that contains the graph id.
   */
  private static function graphId(mixed $config, string $key): ?string {
    $id = \is_array($config) ? $config[$key] ?? NULL : NULL;

    return \is_string($id) && $id !== '' ? $id : NULL;
  }

}
