<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\BrokenMedia;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\BrokenMedia\Pinto as BrokenMediaPinto;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Settings\GraphFacets;
use Drupal\media\Entity\MediaType;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Broken media report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\BrokenMedia\BrokenMedia::class)]
#[Attributes\CoversClass(Reports\BrokenMedia\Controller\BrokenMediaController::class)]
#[Attributes\CoversClass(BrokenMediaPinto\BrokenMediaReport::class)]
#[Attributes\CoversClass(MediaFileMap::class)]
#[Attributes\CoversClass(Bridge\Source\EventListener\EntityPropsListener::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class BrokenMediaTest extends MediaReportTestBase {

  protected static $modules = ['graph_field_test'];

  /**
   * Tests that the report lists a media item without a file entity, and a media item without a file on disk.
   *
   * Remote video, media in use, and media with a file are not listed.
   */
  public function testBrokenMedia(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);

    // Every media node has the source field, and whether the media is of a file.
    $props = [];
    foreach ($this->files()->media(ofFiles: FALSE) as $nodeProps) {
      $props[(string) $nodeProps->string('label')] = [$nodeProps->string(Bridge\Source\EventListener\EntityPropsListener::SOURCE_FIELD), $nodeProps->bool(Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE)];
    }
    \ksort($props);
    self::assertSame([
      'Brochure' => ['field_media_file', TRUE],
      'Brochure (copy)' => ['field_media_file', TRUE],
      'Floor plan' => ['field_media_file', TRUE],
      'Old logo' => ['field_media_image', TRUE],
      'Poster' => ['field_media_image', TRUE],
      'Venue tour' => ['field_media_oembed_video', FALSE],
    ], $props);

    $controller = new Reports\BrokenMedia\Controller\BrokenMediaController($this->brokenMedia(), $this->reportTable());
    self::assertSame([
      ['Floor plan', 'Document', '', 'No file entity'],
      ['Poster', 'Image', 'public://poster.png', 'File not on disk'],
    ], $this->rows($controller->report()->table, [0, 1, 2, 3]));
    self::assertSame([
      ['Media', 'Media type', 'Media type ID', 'File', 'Problem'],
      ['Floor plan', 'Document', 'document', NULL, 'No file entity'],
      ['Poster', 'Image', 'image', 'public://poster.png', 'File not on disk'],
    ], self::exported($this->brokenMedia()->export(), [1, 2, 3, 4, 5]));
    self::assertSame('Media ID', self::exported($this->brokenMedia()->export())[0][0]);

    // The page has the intro, which says that only self-hosted media is checked.
    $page = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    self::assertStringContainsString('Self-hosted media is media of a file the site stores', $html);

    // The filter matches the media `label` and the file `uri`.
    self::assertSame(1, $this->brokenMedia()->entries(new Reports\ReportQuery('POSTER'))->total());

    // The props filter matches the media item props, in PHP.
    $props = static fn (string $props): Reports\ReportQuery => new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => $props])->conditions());
    self::assertSame(1, $this->brokenMedia()->entries($props('bundle: image'))->total());
    self::assertSame(2, $this->brokenMedia()->entries($props('bundle: image, bundle: document'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.broken_media')->getRequirement('_permission'));
  }

  /**
   * Tests the Broken media page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports.
   */
  public function testPage(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\BrokenMedia\BrokenMedia::class)->available());

    $path = '/admin/reports/file-audit/broken-media';
    $this->assertReportPage('auditfiles.broken_media', $path, ['Self-hosted media is media of a file the site stores', 'Floor plan', 'Poster', 'No file entity', 'File not on disk'], [], [1, 2, 3, 4, 5], [
      ['Media', 'Media type', 'Media type ID', 'File', 'Problem'],
      ['Floor plan', 'Document', 'document', '', 'No file entity'],
      ['Poster', 'Image', 'image', 'public://poster.png', 'File not on disk'],
    ]);
    $this->assertReportPage('auditfiles.broken_media', self::filtered($path, 'bundle: image'), ['Poster'], ['Floor plan'], [1, 5], [['Media', 'Problem'], ['Poster', 'File not on disk']]);
  }

  /**
   * Tests that the report reads the file of a media item whose source field type extends the file field item.
   *
   * The field type id is not the id of a core field type. The media item with a file is not listed. The media item
   * without a file on disk is listed with the file.
   */
  public function testFileItemSubclass(): void {
    FieldStorageConfig::create(['entity_type' => 'media', 'field_name' => 'field_media_attachment', 'type' => 'graph_field_test_attachment'])->save();
    MediaType::create(['id' => 'attachment', 'label' => 'Attachment', 'source' => 'file', 'source_configuration' => ['source_field' => 'field_media_attachment']])->save();
    FieldConfig::create(['entity_type' => 'media', 'bundle' => 'attachment', 'field_name' => 'field_media_attachment', 'label' => 'Attachment'])->save();
    $this->createFileMedia('attachment', 'Handbook', $this->createFile('public://handbook.pdf', 'handbook'));
    $this->createFileMedia('attachment', 'Minutes', $this->createFile('public://minutes.pdf', NULL));
    $this->build(['file', 'media', 'node']);

    $props = [];
    foreach ($this->files()->media(ofFiles: FALSE) as $nodeProps) {
      $props[(string) $nodeProps->string('label')] = [$nodeProps->string(Bridge\Source\EventListener\EntityPropsListener::SOURCE_FIELD), $nodeProps->bool(Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE)];
    }
    \ksort($props);
    self::assertSame([
      'Handbook' => ['field_media_attachment', TRUE],
      'Minutes' => ['field_media_attachment', TRUE],
    ], $props);

    $controller = new Reports\BrokenMedia\Controller\BrokenMediaController($this->brokenMedia(), $this->reportTable());
    self::assertSame([
      ['Minutes', 'Attachment', 'public://minutes.pdf', 'File not on disk'],
    ], $this->rows($controller->report()->table, [0, 1, 2, 3]));
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->brokenMedia()->entries()->total());
  }

  private function brokenMedia(): Reports\BrokenMedia\BrokenMedia {
    return new Reports\BrokenMedia\BrokenMedia($this->files(), $this->map(), $this->container->get(Reports\EntityPages::class), $this->container->get(GraphFacets::class));
  }

}
