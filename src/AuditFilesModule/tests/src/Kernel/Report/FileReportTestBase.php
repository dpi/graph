<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Source;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\filter\Entity\FilterFormat;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphPresets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\auditfiles\Traits\ExportTableTrait;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\auditfiles\Traits\ReportTableTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use function Safe\file_put_contents;
use function Safe\mkdir;

/**
 * Base for tests of the file reports, from a graph of the site.
 *
 * The site has pages and files, and no media. The site directory of a Kernel
 * test is in vfsStream, and so is the private directory, beside the public
 * directory.
 */
abstract class FileReportTestBase extends KernelTestBase {

  use ExportTableTrait;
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
    'node',
    'text',
    'filter',
    'pinto',
    'graph',
    'auditfiles',
  ];

  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    mkdir($this->siteDirectory . '/private', 0775);
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
  }

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'file', 'node', 'filter']);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    // Enabling features rebuilds the container, so the features are enabled before the test builds graphs or sets
    // services.
    $this->enableFeatures();
  }

  /**
   * Creates the site of the report page tests, then builds the graph.
   *
   * The site has a page that links to two files that are not on disk, a file
   * entity with the file on disk, and a file entity without. The graph is the
   * audited graph, and the current user can view the reports and the page.
   */
  final protected function createPageSite(): void {
    $this->createBodyField();
    $generator = $this->container->get('file_url_generator');
    Node::create([
      'type' => 'page',
      'title' => 'Linking',
      'body' => [
        'value' => \sprintf('<a href="%s">Gone</a><video src="%s"></video>', $generator->generateString('public://gone.pdf'), $generator->generateString('public://2026/clip.mp4')),
        'format' => 'full_html',
      ],
    ])->save();
    file_put_contents('public://brochure.pdf', 'brochure');
    foreach (['public://brochure.pdf', 'public://leaflet.pdf'] as $uri) {
      $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
      $file->setPermanent();
      $file->save();
    }
    $this->build(['file', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->setUpCurrentUser(permissions: ['access file audit reports', 'access content']);
  }

  /**
   * Adds a body field to pages, and the Full HTML text format.
   */
  final protected function createBodyField(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
  }

  final protected function fileNodes(): FileNodes {
    return new FileNodes($this->graph, $this->container->get('router.route_provider'), $this->auditedRevisions());
  }

  final protected function fileSystems(): Source\FileSystem\FileSystems {
    return $this->container->get(Source\FileSystem\FileSystems::class);
  }

  /**
   * Gets the referrers service, which reads the test graph.
   */
  final protected function fileReferrers(): Reports\FileReferrers {
    return new Reports\FileReferrers(new Bridge\Usage\UsageResolver($this->graph), $this->container->get(GraphEntities::class), $this->container->get(GraphPresets::class), $this->fileNodes());
  }

}
