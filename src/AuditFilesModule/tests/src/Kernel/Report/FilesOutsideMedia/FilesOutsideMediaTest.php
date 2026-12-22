<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\FilesOutsideMedia;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FilesOutsideMedia\Pinto as FilesOutsideMediaPinto;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Files outside media report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\FilesOutsideMedia\FilesOutsideMedia::class)]
#[Attributes\CoversClass(Reports\FilesOutsideMedia\Controller\FilesOutsideMediaController::class)]
#[Attributes\CoversClass(FilesOutsideMediaPinto\FilesOutsideMediaReport::class)]
#[Attributes\CoversClass(MediaFileMap::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class FilesOutsideMediaTest extends MediaReportTestBase {

  /**
   * Tests that the report lists a file uploaded to a file field.
   *
   * The file is listed with the page that uses the file. A file of a media
   * item, or a media thumbnail, is not listed.
   */
  public function testFilesOutsideMedia(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);

    $table = (new Reports\FilesOutsideMedia\Controller\FilesOutsideMediaController($this->filesOutsideMedia(), $this->reportTable()))->report()->table;
    self::assertSame([['programme.pdf', 'public://programme.pdf', 'Programme']], $this->rows($table, [0, 1, 2]));
    self::assertSame([['File', 'URI', 'Used by'], ['programme.pdf', 'public://programme.pdf', 'Programme']], self::exported($this->filesOutsideMedia()->export(), [1, 2, 3]));

    // The filter matches the file `uri`.
    self::assertSame(1, $this->filesOutsideMedia()->entries(new Reports\ReportQuery('programme'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.files_outside_media')->getRequirement('_permission'));
  }

  /**
   * Tests the Files outside media page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports.
   */
  public function testPage(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\FilesOutsideMedia\FilesOutsideMedia::class)->available());

    $path = '/admin/reports/file-audit/files-outside-media';
    $this->assertReportPage('auditfiles.files_outside_media', $path, ['programme.pdf', 'Programme'], ['brochure.pdf'], [1, 2, 3], [['File', 'URI', 'Used by'], ['programme.pdf', 'public://programme.pdf', 'Programme']]);
    $this->assertReportPage('auditfiles.files_outside_media', self::filtered($path, 'type: media'), ['A media item is of every file entity.'], ['programme.pdf'], [1], [['File']]);
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->filesOutsideMedia()->entries()->total());
  }

  /**
   * Tests that the report has nothing to check without the media module.
   */
  public function testNoMediaModule(): void {
    $this->createSite();
    $this->build(['file', 'node']);
    $this->disableModules(['media']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);

    $report = $this->container->get(Reports\FilesOutsideMedia\FilesOutsideMedia::class);
    self::assertFalse($report->available());
    self::assertSame(0, $report->entries()->total());
  }

  private function filesOutsideMedia(): Reports\FilesOutsideMedia\FilesOutsideMedia {
    return new Reports\FilesOutsideMedia\FilesOutsideMedia($this->files(), $this->map(), $this->fileReferrers(), $this->container->get('module_handler'), $this->container->get(Reports\EntityPages::class));
  }

}
