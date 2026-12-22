<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\DependencyInjection\FileUsageNodePass;
use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Hook\AuditfilesRequirements;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\auditfiles\Sync\FileUsageSync;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Report\BrokenReferences;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphSources;
use Drupal\graph\Sync\GraphUpdates;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\auditfiles\Traits\FileUsageTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Tests the file usage source, the file usage sync and the status report.
 *
 * The source adds a usage node for each file that Drupal records usage of, with an edge to the file entity node. The
 * file entity node has `present` only when the file entity exists. The usage node of a file is synced when the usage
 * changes.
 */
#[Attributes\CoversClass(FileUsageSource::class)]
#[Attributes\CoversClass(FileUsageNode::class)]
#[Attributes\CoversClass(FileUsageNodePass::class)]
#[Attributes\CoversClass(FileUsageSync::class)]
#[Attributes\CoversClass(FileUsageGraphs::class)]
#[Attributes\CoversClass(AuditedGraph::class)]
#[Attributes\CoversClass(Reports\ManagedNotUsed\ManagedNotUsed::class)]
#[Attributes\CoversClass(Reports\UsedNotManaged\UsedNotManaged::class)]
#[Attributes\CoversClass(Reports\UsedNotReferenced\UsedNotReferenced::class)]
#[Attributes\CoversClass(Reports\ReferencedNotUsed\ReferencedNotUsed::class)]
#[Attributes\CoversClass(AuditfilesRequirements::class)]
#[Attributes\CoversClass(AuditfilesSettings::class)]
#[Attributes\CoversClass(Reports\FileReports::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class FileUsageTest extends KernelTestBase {

  use FileUsageTrait;
  use GraphFeaturesTrait;
  use GraphStoreTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'pinto',
    'graph',
    'auditfiles',
  ];

  /**
   * The graph of the default connection, when a test syncs to the graph.
   *
   * The graph is dropped in tearDown().
   */
  private ?AdapterGraphStore $default = NULL;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The store of the live graph is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'file', 'graph']);
    // The features that a graph enables by default, such as the `uri` and `label` of each file entity.
    $this->enableFeatures();
    // The audited graph is the `site` graph that a test creates, if the test creates one.
    $this->config('auditfiles.settings')->set('graph', 'site')->save();
  }

  protected function tearDown(): void {
    $this->default?->drop();
    $this->store?->drop();
    parent::tearDown();
  }

  /**
   * Tests that a graph can have the source, after the sources of the graph module.
   */
  public function testSourceOffered(): void {
    $sources = $this->container->get(GraphSources::class);
    $names = \array_keys($sources->all());
    self::assertSame($sources->own(), \array_slice($names, 0, \count($sources->own())));
    self::assertContains(FileUsageSource::NAME, \array_slice($names, \count($sources->own())));
    self::assertSame('File usage', $sources->label(FileUsageSource::NAME));
  }

  /**
   * Tests the usage node of a file.
   *
   * A file with usage has a usage node, which is an origin, with an edge to the file entity node. A file without usage
   * has no usage node. Each file entity node is `present`. The node of a file id that only usage names is not.
   */
  public function testUsageNode(): void {
    [$used, $unused] = $this->files();
    $this->build(['file'], [...GraphSources::OWN, FileUsageSource::class]);

    $usage = FileUsageNode::of((string) $used->id());
    $node = $this->graph->loadNode($usage->id());
    // Read back as FileUsageNode, which FileUsageNodePass adds to the node factory of the site. The other nodes are
    // unchanged.
    self::assertInstanceOf(FileUsageNode::class, $node?->node);
    self::assertInstanceOf(Bridge\Node\DrupalEntityNode::class, $this->graph->loadNode(self::fileNode($used))?->node);
    self::assertSame(['type' => 'file-usage', 'label' => 'File usage', 'fileId' => (string) $used->id()], self::withoutOrigins($node->props->toArray()));
    self::assertSame([self::fileNode($used)->value], $this->targets($usage->id()));
    $edges = $this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: $usage->id(),
    ));
    self::assertSame(FileUsageSource::RELATION, $edges[$edges->ids()[0]]['relation'] ?? NULL);
    // The usage node is an origin, so a change to the usage syncs only the usage node.
    self::assertSame([$usage->id()->value], $node->props->get('origins'));
    self::assertNull($this->graph->loadNode(FileUsageNode::of((string) $unused->id())->id()));

    foreach ([$used, $unused] as $file) {
      self::assertTrue($this->graph->loadNode(self::fileNode($file))?->props->get(Bridge\Node\DrupalEntityNode::PRESENT), (string) $file->getFilename());
    }
    $unmanaged = FileUsageNode::of(self::UNMANAGED);
    $file = $this->graph->loadNode($unmanaged->file());
    self::assertNotNull($file);
    self::assertNull($file->props->get(Bridge\Node\DrupalEntityNode::PRESENT));
    self::assertSame('file', $file->props->get('entityType'));
    self::assertSame([$unmanaged->file()->value], $this->targets($unmanaged->id()));
    self::assertSame([$unmanaged->id()->value], $file->props->get('origins'));
  }

  /**
   * Tests that the steps are the file ids with usage, and add up to the step count.
   *
   * Each usage node brings the file entity node too, so the nodes outnumber the steps.
   */
  public function testSteps(): void {
    $this->files();
    $steps = [];
    $source = $this->container->get(FileUsageSource::class)
      ->withStep(static function (int $step) use (&$steps): void {
        $steps[] = $step;
      });
    self::assertSame('files', $source->stepUnit());
    self::assertSame(2, $source->stepCount());

    $nodes = 0;
    foreach ($source->nodes() as $_) {
      $nodes++;
    }
    self::assertSame([2], $steps);
    self::assertSame(4, $nodes);
  }

  /**
   * Tests that a graph without the source has no usage.
   *
   * The file entity node is still `present`.
   */
  public function testNoSource(): void {
    Graph::create(['id' => 'content', 'label' => 'Content', 'connection' => 'drupal'])->setSources(['filesystem', 'drupal-entities'])->save();
    $this->config('auditfiles.settings')->set('graph', 'content')->save();
    [$used] = $this->files();
    $this->build(['file'], [Bridge\Source\DrupalFileSystemSource::class, Bridge\Source\EntityGraphSource::class]);

    self::assertNull($this->graph->loadNode(FileUsageNode::of((string) $used->id())->id()));
    self::assertTrue($this->graph->loadNode(self::fileNode($used))?->props->get(Bridge\Node\DrupalEntityNode::PRESENT));
  }

  /**
   * Tests that usage changes sync the usage node.
   *
   * In a live graph that has the source, adding usage of a file adds a usage node, and deleting the usage removes the
   * node, because the usage origin is synced. A live graph without the source is not synced for usage.
   */
  public function testUsageSync(): void {
    $sources = [...$this->container->get(GraphSources::class)->own(), FileUsageSource::NAME];
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'updates' => GraphUpdates::Live->value])->setSources($sources)->save();
    $namespace = 'content_' . $this->databasePrefix;
    Graph::create(['id' => 'content', 'label' => 'Content', 'connection' => 'drupal', 'namespace' => $namespace, 'updates' => GraphUpdates::Live->value])
      ->setSources(\array_values(\array_diff($sources, [FileUsageSource::NAME])))
      ->save();
    $this->container->get('kernel')->rebuildContainer();
    $site = $this->container->get(GraphStoreInterface::class);
    self::assertInstanceOf(AdapterGraphStore::class, $site);
    $this->default = $site;
    $site->ensureSchema();
    $content = $this->store('drupal', $namespace);
    $content->ensureSchema();

    $file = $this->file('report.pdf');
    $usage = FileUsageNode::of((string) $file->id())->id();
    foreach ([$site, $content] as $store) {
      self::assertTrue($store->loadNode(self::fileNode($file))?->props->get(Bridge\Node\DrupalEntityNode::PRESENT));
      self::assertNull($store->loadNode($usage));
    }

    $fileUsage = $this->container->get('file.usage');
    self::assertInstanceOf(FileUsageSync::class, $fileUsage);
    $fileUsage->add($file, 'file', 'user', '1');
    self::assertNotNull($site->loadNode($usage));
    self::assertSame([self::fileNode($file)->value], \array_map(static fn (Edge\Edge $edge): string => $edge->to->id()->value, $site->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: $usage,
    ))->ids()));
    // Only the graph that has the source is synced.
    self::assertNull($content->loadNode($usage));
    // Usage by another entity does not change a node.
    $fileUsage->add($file, 'file', 'user', '2');
    $fileUsage->delete($file, 'file', 'user', '1');
    self::assertNotNull($site->loadNode($usage));
    $fileUsage->delete($file, 'file', 'user', '2');
    self::assertNull($site->loadNode($usage));
    self::assertTrue($site->loadNode(self::fileNode($file))?->props->get(Bridge\Node\DrupalEntityNode::PRESENT));

    // When no live graph has the source, usage changes are not synced.
    Graph::load('site')?->setSources(\array_values(\array_diff($sources, [FileUsageSource::NAME])))->save();
    $this->container->get('file.usage')->add($file, 'file', 'user', '1');
    self::assertNull($site->loadNode($usage));
  }

  /**
   * Tests the status report entries.
   *
   * The status report has an entry for each report, with the same state as the File audit diagram:
   * - an error when the report lists entries.
   * - OK when the report lists no entries.
   * - a warning when the report had nothing to check. For example, no content references a file, or no graph has the
   *   file usage source.
   *
   * Each entry shows how long counting took. The status report has no entries when the settings turn the entries
   * off.
   */
  public function testStatusReport(): void {
    $this->installConfig(['auditfiles']);
    // The module installs a graph with the source, which is the audited graph.
    $installed = $this->audited();
    self::assertSame('auditfiles', $installed->id());
    self::assertTrue($installed->hasSource(FileUsageSource::NAME));
    self::assertTrue($this->graphs()->audited());
    $this->config('auditfiles.settings')->set('graph', 'site')->save();
    $this->files();
    $this->build(['file'], [...GraphSources::OWN, FileUsageSource::class]);

    // There is no audited graph, so the usage reports have nothing to check.
    self::assertSame([
      'auditfiles_orphaned_files' => RequirementSeverity::OK,
      'auditfiles_files_not_on_disk' => RequirementSeverity::OK,
      'auditfiles_broken_file_links' => RequirementSeverity::Warning,
      'auditfiles_unused_files' => RequirementSeverity::Warning,
      'auditfiles_dangling_usage' => RequirementSeverity::Warning,
      'auditfiles_stale_usage' => RequirementSeverity::Warning,
      'auditfiles_untracked_files' => RequirementSeverity::Warning,
      // The site has no media.
      'auditfiles_broken_media' => RequirementSeverity::Warning,
      'auditfiles_unused_media' => RequirementSeverity::Warning,
      'auditfiles_files_outside_media' => RequirementSeverity::Warning,
      'auditfiles_shared_media_files' => RequirementSeverity::Warning,
      'auditfiles_missing_media' => RequirementSeverity::Warning,
    ], self::severities($this->requirements()->runtime()));

    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->setSources([...$this->container->get(GraphSources::class)->own(), FileUsageSource::NAME])->save();
    $requirements = $this->requirements()->runtime();
    // No content references a file, so the reference reports have nothing to check.
    self::assertSame([
      'auditfiles_orphaned_files' => RequirementSeverity::OK,
      'auditfiles_files_not_on_disk' => RequirementSeverity::OK,
      'auditfiles_broken_file_links' => RequirementSeverity::Warning,
      'auditfiles_unused_files' => RequirementSeverity::Error,
      'auditfiles_dangling_usage' => RequirementSeverity::Error,
      'auditfiles_stale_usage' => RequirementSeverity::Error,
      'auditfiles_untracked_files' => RequirementSeverity::Warning,
      // The site has no media.
      'auditfiles_broken_media' => RequirementSeverity::Warning,
      'auditfiles_unused_media' => RequirementSeverity::Warning,
      'auditfiles_files_outside_media' => RequirementSeverity::Warning,
      'auditfiles_shared_media_files' => RequirementSeverity::Warning,
      'auditfiles_missing_media' => RequirementSeverity::Warning,
    ], self::severities($requirements));
    self::assertSame('File audit: Unused files', self::text($requirements['auditfiles_unused_files']['title']));
    self::assertMatchesRegularExpression('/^1 failure, [\d.]+ ms$/', self::text($requirements['auditfiles_unused_files']['value']));
    self::assertMatchesRegularExpression('/^0 failures, [\d.]+ ms$/', self::text($requirements['auditfiles_orphaned_files']['value']));
    self::assertMatchesRegularExpression('/^Nothing to check, [\d.]+ ms$/', self::text($requirements['auditfiles_broken_file_links']['value']));
    self::assertStringContainsString('href="/admin/reports/file-audit/unused-files"', self::text($requirements['auditfiles_unused_files']['description']));

    $this->config('auditfiles.settings')->set('status-report', FALSE)->save();
    self::assertSame([], $this->requirements()->runtime());
  }

  /**
   * @return list<string>
   *   The nodes that a node has edges to.
   */
  private function targets(Id\NodeId $id): array {
    return \array_map(static fn (Edge\Edge $edge): string => $edge->to->id()->value, $this->graph->algorithm(Algorithm\Neighbours\Neighbours::class)->find(new Algorithm\Neighbours\NeighboursQuery(
      ids: $id,
    ))->ids());
  }

  private static function text(mixed $value): string {
    self::assertTrue(\is_string($value) || $value instanceof \Stringable);

    return (string) $value;
  }

  /**
   * Gets the status report entries, from reports that read the test graph.
   */
  private function requirements(): AuditfilesRequirements {
    $graphs = $this->graphs();
    $files = new FileNodes($this->graph, $this->container->get('router.route_provider'), new AuditedRevisions($this->container->get(AuditfilesSettings::class)));
    $entities = $this->container->get(GraphEntities::class);
    $referrers = new Reports\FileReferrers(new Bridge\Usage\UsageResolver($this->graph), $entities, $this->container->get(GraphPresets::class), $files);
    $pages = $this->container->get(Reports\EntityPages::class);
    $facets = $this->container->get(GraphFacets::class);
    $map = new MediaFileMap($this->graph, $files);

    return new AuditfilesRequirements($this->container->get(AuditfilesSettings::class), new Reports\FileReports(
      $this->graph,
      $files,
      $graphs,
      new ServiceLocator([
        AuditReport::OrphanedFiles->value => static fn(): Reports\OrphanedFiles\OrphanedFiles => new Reports\OrphanedFiles\OrphanedFiles($files, $entities),
        AuditReport::FilesNotOnDisk->value => static fn(): Reports\FilesNotOnDisk\FilesNotOnDisk => new Reports\FilesNotOnDisk\FilesNotOnDisk($files),
        AuditReport::BrokenFileLinks->value => static fn(): Reports\MissingFiles\MissingFiles => new Reports\MissingFiles\MissingFiles($files, $referrers),
        AuditReport::UnusedFiles->value => static fn(): Reports\ManagedNotUsed\ManagedNotUsed => new Reports\ManagedNotUsed\ManagedNotUsed($files, $graphs, $pages),
        AuditReport::DanglingUsage->value => static fn(): Reports\UsedNotManaged\UsedNotManaged => new Reports\UsedNotManaged\UsedNotManaged($files, $graphs),
        AuditReport::StaleUsage->value => static fn(): Reports\UsedNotReferenced\UsedNotReferenced => new Reports\UsedNotReferenced\UsedNotReferenced($files, $graphs, $pages),
        AuditReport::UntrackedFiles->value => static fn(): Reports\ReferencedNotUsed\ReferencedNotUsed => new Reports\ReferencedNotUsed\ReferencedNotUsed($files, $graphs, $referrers, $pages),
        AuditReport::BrokenMedia->value => static fn(): Reports\BrokenMedia\BrokenMedia => new Reports\BrokenMedia\BrokenMedia($files, $map, $pages, $facets),
        AuditReport::UnusedMedia->value => static fn(): Reports\UnusedMedia\UnusedMedia => new Reports\UnusedMedia\UnusedMedia($files, $pages, $facets),
        AuditReport::FilesOutsideMedia->value => fn(): Reports\FilesOutsideMedia\FilesOutsideMedia => new Reports\FilesOutsideMedia\FilesOutsideMedia($files, $map, $referrers, $this->container->get('module_handler'), $pages),
        AuditReport::SharedMediaFiles->value => static fn(): Reports\SharedMediaFiles\SharedMediaFiles => new Reports\SharedMediaFiles\SharedMediaFiles($files, $map, $entities, $pages),
        AuditReport::MissingMedia->value => fn(): Reports\MissingMedia\MissingMedia => new Reports\MissingMedia\MissingMedia(new BrokenReferences($this->graph, $entities, $this->container->get('router.route_provider')), new AuditedRevisions($this->container->get(AuditfilesSettings::class))),
      ]),
    ), $this->container->get(EnabledReports::class));
  }

  /**
   * Gets the severity of each status report entry.
   *
   * @param array<string, array<string, mixed>> $requirements
   *   The entries.
   *
   * @return array<string, mixed>
   *   The severities, with the same keys as the entries.
   */
  private static function severities(array $requirements): array {
    return \array_map(static fn (array $requirement): mixed => $requirement['severity'], $requirements);
  }

}
