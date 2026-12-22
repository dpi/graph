<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\MediaFiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MediaFiles\Pinto as MediaFilesPinto;
use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\file\Entity\File;
use Drupal\graph\Settings\GraphFacets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\Tests\auditfiles\Traits\ExportTableTrait;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;

/**
 * Tests the Media files report, from a graph of the site.
 *
 * The report lists the media of a file entity (self-hosted media), and not
 * remote media.
 */
#[Attributes\CoversClass(Reports\MediaFiles\Controller\MediaFilesController::class)]
#[Attributes\CoversClass(Reports\MediaFiles\MediaFiles::class)]
#[Attributes\CoversClass(MediaFilesPinto\MediaFilesReport::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\CoversClass(Bridge\Source\EventListener\EntityPropsListener::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class MediaFilesTest extends KernelTestBase {

  use ExportTableTrait;
  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use ReportPageTrait;
  use UserCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'pinto',
    'graph',
    'auditfiles',
  ];

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media']);
    // Enabling features rebuilds the container, so the features are enabled before the test builds graphs or sets
    // services.
    $this->enableFeatures();
  }

  /**
   * Tests that the report lists the media of a file entity.
   *
   * Each media node has whether the media is of a file entity. The report
   * lists those media in label order, each linked to the graph page, and skips
   * remote video. Only graph administrators can view the report.
   */
  public function testMediaFiles(): void {
    $document = $this->createMediaType('file', ['id' => 'document', 'label' => 'Document']);
    $image = $this->createMediaType('image', ['id' => 'image', 'label' => 'Image']);
    $remote = $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    $brochure = $this->createFileMedia($document, 'public://brochure.pdf', 'Brochure');
    $hero = $this->createFileMedia($image, 'public://hero.png', 'Hero');
    $video = Media::create([
      'bundle' => 'remote_video',
      'name' => 'Talk',
      $this->sourceField($remote) => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
    $video->save();
    $this->build(['file', 'media']);

    $props = [];
    foreach ([$brochure, $hero, $video] as $media) {
      $props[(string) $media->label()] = $this->graph->loadNode(self::nodeId($media))?->props->bool(Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE);
    }
    self::assertSame(['Brochure' => TRUE, 'Hero' => TRUE, 'Talk' => FALSE], $props);

    $controller = new Reports\MediaFiles\Controller\MediaFilesController($this->mediaFiles(), new Reports\FileReportTable($this->container->get('pager.manager'), $this->container->get(AuditfilesSettings::class), $this->container->get('redirect.destination')));
    $table = $controller->report()->table;
    self::assertIsArray($table['#rows'] ?? NULL);
    $renderer = $this->container->get('renderer');
    // The page has the intro, then the table, and is never cached.
    $page = $controller();
    $html = (string) $renderer->renderInIsolation($page);
    self::assertStringContainsString('<p>Every self-hosted media item', $html);
    self::assertStringNotContainsString('Talk', $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);
    $rows = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      [$cell, $bundle] = $row;
      self::assertIsArray($cell);
      self::assertIsString($bundle);
      self::assertIsArray($cell['data'] ?? NULL);
      $html = (string) $renderer->renderInIsolation($cell['data']);
      self::assertStringContainsString('class="graph-node-link"', $html, $bundle);
      $rows[] = [\trim(\strip_tags($html)), $bundle];
    }
    self::assertSame([['Brochure', 'Document'], ['Hero', 'Image']], $rows);
    // The user cannot update media, so no row has the Edit link.
    $rendered = $table;
    self::assertStringNotContainsString('>Edit<', (string) $renderer->renderInIsolation($rendered));
    // The export has the id and label of each media item, the label and id of the media type, and no edit form.
    self::assertSame([
      ['Media ID', 'Media', 'Media type', 'Media type ID', 'Edit link'],
      [(string) $brochure->id(), 'Brochure', 'Document', 'document', NULL],
      [(string) $hero->id(), 'Hero', 'Image', 'image', NULL],
    ], self::exported($controller->filtered()->export()));

    // The filter matches the label.
    $entries = $this->mediaFiles()->entries(new Reports\ReportQuery('hER'));
    self::assertSame(1, $entries->total());
    self::assertSame(['Hero'], \array_map(static fn ($entry): string => $entry->label, $entries->entries()));
    self::assertSame([['Media'], ['Hero']], self::exported($this->mediaFiles()->export(new Reports\ReportQuery('hER')), [1]));

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.media_files')->getRequirement('_permission'));
  }

  /**
   * Tests the Media files page, with the filter form, the Export actions and the exports.
   *
   * The page lists each media item of a file. Filtering by props keeps the matching media items, on the page and in
   * the exports.
   */
  public function testPage(): void {
    $this->createFileMedia($this->createMediaType('file', ['id' => 'document', 'label' => 'Document']), 'public://brochure.pdf', 'Brochure');
    $this->createFileMedia($this->createMediaType('image', ['id' => 'image', 'label' => 'Image']), 'public://hero.png', 'Hero');
    $this->build(['file', 'media']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->setUpCurrentUser(permissions: ['access file audit reports']);
    self::assertTrue($this->mediaFiles()->available());

    $path = '/admin/reports/file-audit/media-files';
    $this->assertReportPage('auditfiles.media_files', $path, ['Every self-hosted media item', 'Brochure', 'Hero'], [], [1, 2, 3], [['Media', 'Media type', 'Media type ID'], ['Brochure', 'Document', 'document'], ['Hero', 'Image', 'image']]);
    $this->assertReportPage('auditfiles.media_files', self::filtered($path, 'bundle: image'), ['Hero'], ['Brochure'], [1], [['Media'], ['Hero']]);
    $this->assertReportPage('auditfiles.media_files', self::filtered($path, 'bundle: remote_video'), ['The graph has no media of a file.'], ['Hero'], [1], [['Media']]);
  }

  /**
   * Creates a media item of a new file entity, with the file on disk.
   */
  private function createFileMedia(MediaTypeInterface $type, string $uri, string $name): MediaInterface {
    file_put_contents($uri, $name);
    $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
    $file->setPermanent();
    $file->save();
    $media = Media::create([
      'bundle' => $type->id(),
      'name' => $name,
      $this->sourceField($type) => ['target_id' => $file->id()],
    ]);
    $media->save();

    return $media;
  }

  /**
   * Gets the source field of a media type.
   */
  private function sourceField(MediaTypeInterface $type): string {
    return (string) $type->getSource()->getSourceFieldDefinition($type)?->getName();
  }

  private function mediaFiles(): Reports\MediaFiles\MediaFiles {
    return new Reports\MediaFiles\MediaFiles(new FileNodes($this->graph, $this->container->get('router.route_provider'), new AuditedRevisions($this->container->get(AuditfilesSettings::class))), $this->container->get(Reports\EntityPages::class), $this->container->get(GraphFacets::class));
  }

}
