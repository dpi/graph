<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\SharedMediaFiles;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\SharedMediaFiles\Pinto as SharedMediaFilesPinto;
use Drupal\graph\Display\GraphEntities;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Shared media files report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\SharedMediaFiles\SharedMediaFiles::class)]
#[Attributes\CoversClass(Reports\SharedMediaFiles\Controller\SharedMediaFilesController::class)]
#[Attributes\CoversClass(SharedMediaFilesPinto\SharedMediaFilesReport::class)]
#[Attributes\CoversClass(MediaFileMap::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class SharedMediaFilesTest extends MediaReportTestBase {

  /**
   * Tests that the report lists a file of two media items.
   */
  public function testSharedMediaFiles(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);

    $table = (new Reports\SharedMediaFiles\Controller\SharedMediaFilesController($this->sharedMediaFiles(), $this->reportTable()))->report()->table;
    self::assertSame([['brochure.pdf', 'public://brochure.pdf', 'Brochure Brochure (copy)']], $this->rows($table, [0, 1, 2]));
    // Each media item of the file is on a separate line.
    self::assertSame([['File', 'URI', 'Media'], ['brochure.pdf', 'public://brochure.pdf', "Brochure\nBrochure (copy)"]], self::exported($this->sharedMediaFiles()->export(), [1, 2, 3]));

    // The filter matches the file `uri`.
    self::assertSame(0, $this->sharedMediaFiles()->entries(new Reports\ReportQuery('logo'))->total());

    // The props filter matches the file entity props.
    $props = static fn (string $props): Reports\ReportQuery => new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => $props])->conditions());
    self::assertSame(1, $this->sharedMediaFiles()->entries($props('type: file'))->total());
    self::assertSame(0, $this->sharedMediaFiles()->entries($props('type: media'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.shared_media_files')->getRequirement('_permission'));
  }

  /**
   * Tests the Shared media files page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. Each media item of the shared file
   * is on a separate line of the export.
   */
  public function testPage(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\SharedMediaFiles\SharedMediaFiles::class)->available());

    $path = '/admin/reports/file-audit/shared-media-files';
    $this->assertReportPage('auditfiles.shared_media_files', $path, ['brochure.pdf', 'Brochure (copy)'], ['programme.pdf'], [1, 2, 3], [['File', 'URI', 'Media'], ['brochure.pdf', 'public://brochure.pdf', "Brochure\nBrochure (copy)"]]);
    $this->assertReportPage('auditfiles.shared_media_files', self::filtered($path, 'type: file'), ['brochure.pdf'], [], [1], [['File'], ['brochure.pdf']]);
    $this->assertReportPage('auditfiles.shared_media_files', self::filtered($path, 'type: media'), ['No two media items are of the same file.'], ['brochure.pdf'], [1], [['File']]);
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->sharedMediaFiles()->entries()->total());
  }

  private function sharedMediaFiles(): Reports\SharedMediaFiles\SharedMediaFiles {
    return new Reports\SharedMediaFiles\SharedMediaFiles($this->files(), $this->map(), $this->container->get(GraphEntities::class), $this->container->get(Reports\EntityPages::class));
  }

}
