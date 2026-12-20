<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphSources;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\auditfiles\Traits\FileUsageTrait;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\auditfiles\Traits\ReportTableTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;

/**
 * Base for tests of the file usage reports, from a graph of the site.
 *
 * The file usage reports compare the usage that Drupal records with file
 * entities or with references. The audited graph is the `site` graph that a
 * test creates, if the test creates one.
 */
abstract class FileUsageReportTestBase extends KernelTestBase {

  use FileUsageTrait;
  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use ReportPageTrait;
  use ReportTableTrait;
  use UserCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'pinto',
    'graph',
    'auditfiles',
  ];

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
    $this->config('auditfiles.settings')->set('graph', 'site')->save();
  }

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  /**
   * Creates the `site` graph, with the file usage source.
   */
  final protected function createSiteGraph(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->setSources([...$this->container->get(GraphSources::class)->own(), FileUsageSource::NAME])->save();
  }

  /**
   * Audits the `content` graph, without the file usage source, then builds the graph.
   */
  final protected function buildWithoutSource(): void {
    Graph::create(['id' => 'content', 'label' => 'Content', 'connection' => 'drupal'])->setSources(['filesystem', 'drupal-entities'])->save();
    $this->config('auditfiles.settings')->set('graph', 'content')->save();
    $this->files();
    $this->build(['file'], [Bridge\Source\DrupalFileSystemSource::class, Bridge\Source\EntityGraphSource::class]);
  }

  /**
   * Creates files that content references, with and without usage.
   *
   * The files of files() are used by user 1 or unused, and referenced by
   * nothing. The current user can view the referrers.
   *
   * @param list<string> $permissions
   *   The permissions of the current user, beside viewing the referrers.
   *
   * @return array{0: \Drupal\file\FileInterface, 1: \Drupal\file\FileInterface, 2: \Drupal\file\FileInterface, 3: \Drupal\file\FileInterface}
   *   The used file, the unused file, a referenced file with usage, then a
   *   referenced file without usage.
   */
  final protected function createReferences(array $permissions = []): array {
    $this->installEntitySchema('entity_test');
    FieldStorageConfig::create(['entity_type' => 'entity_test', 'field_name' => 'field_attachment', 'type' => 'file'])->save();
    FieldConfig::create(['entity_type' => 'entity_test', 'bundle' => 'entity_test', 'field_name' => 'field_attachment', 'label' => 'Attachment'])->save();
    [$used, $unused] = $this->files();
    // Referenced, and used, because the file field records the usage.
    $manual = $this->file('manual.pdf');
    EntityTest::create(['name' => 'Manual page', 'field_attachment' => $manual])->save();
    // Referenced, and the usage that the file field recorded is deleted.
    $leaflet = $this->file('leaflet.pdf');
    EntityTest::create(['name' => 'Leaflet page', 'field_attachment' => $leaflet])->save();
    $this->container->get('database')->delete('file_usage')->condition('fid', $leaflet->id())->execute();
    // A referrer is listed when the user can view the entity.
    $this->setUpCurrentUser([], [...$permissions, 'view test entity']);

    return [$used, $unused, $manual, $leaflet];
  }

  /**
   * Creates the site of the report page tests, then builds the audited graph.
   *
   * One file is used by user 1, one file is unused, usage names a file id that
   * no file entity has, and content references a file without usage.
   */
  final protected function createPageSite(): void {
    $this->createReferences(['access file audit reports']);
    // Saving the graph invalidates the container, which is built with the audited graph.
    $this->createSiteGraph();
    $this->container->get('kernel')->rebuildContainer();
    $this->build(['file', 'entity_test'], [...GraphSources::OWN, FileUsageSource::class]);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
  }

  final protected function fileNodes(): FileNodes {
    return new FileNodes($this->graph, $this->container->get('router.route_provider'), $this->auditedRevisions());
  }

  /**
   * Gets the referrers service, which reads the test graph.
   */
  final protected function fileReferrers(): Reports\FileReferrers {
    return new Reports\FileReferrers(new Bridge\Usage\UsageResolver($this->graph), $this->container->get(GraphEntities::class), $this->container->get(GraphPresets::class), $this->fileNodes());
  }

}
