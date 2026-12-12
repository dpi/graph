<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\FilesNotOnDisk;

use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FilesNotOnDisk\Pinto as FilesNotOnDiskPinto;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\node\Entity\Node;
use Drupal\Tests\auditfiles\Kernel\Report\FileReportTestBase;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;

/**
 * Tests the Files not on disk report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\FilesNotOnDisk\Controller\FilesNotOnDiskController::class)]
#[Attributes\CoversClass(Reports\FilesNotOnDisk\FilesNotOnDisk::class)]
#[Attributes\CoversClass(FilesNotOnDiskPinto\FilesNotOnDiskReport::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class FilesNotOnDiskTest extends FileReportTestBase {

  /**
   * Tests that the report lists the file entities whose file is not on disk.
   *
   * Each file entity is listed with the file entity id. A file entity that content uses is listed the same. A file
   * entity with the file on disk, and a file on disk without a file entity, are not listed.
   */
  public function testFilesNotOnDisk(): void {
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_file', 'type' => 'file'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_file', 'label' => 'File'])->save();
    file_put_contents('public://brochure.pdf', 'brochure');
    file_put_contents('public://stray.pdf', 'no file entity');
    $files = [];
    foreach (['public://brochure.pdf', 'public://gone.pdf', 'private://2026/lost.pdf'] as $uri) {
      $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
      $file->setPermanent();
      $file->save();
      $files[\basename($uri)] = $file;
    }
    Node::create(['type' => 'page', 'title' => 'Programme', 'field_file' => $files['gone.pdf']])->save();
    $this->build(['file', 'node']);
    $this->setUpCurrentUser(permissions: ['access content']);

    $report = new Reports\FilesNotOnDisk\FilesNotOnDisk($this->fileNodes());
    $controller = new Reports\FilesNotOnDisk\Controller\FilesNotOnDiskController($report, $this->reportTable());
    // The page has the intro, then the table, and is never cached.
    $page = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    self::assertStringContainsString('<p>File entities whose file is not in the site file systems', $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);

    // In `uri` order, each with the file entity id first.
    $table = $controller->report()->table;
    self::assertIsArray($table['#header'] ?? NULL);
    self::assertSame(['File ID', 'File', 'URI'], \array_map(static fn(mixed $header): string => $header instanceof \Stringable ? (string) $header : '', $table['#header']));
    self::assertSame([
      [(string) $files['lost.pdf']->id(), 'lost.pdf', 'private://2026/lost.pdf'],
      [(string) $files['gone.pdf']->id(), 'gone.pdf', 'public://gone.pdf'],
    ], $this->rows($table));
    self::assertSame([
      ['File ID', 'File', 'URI'],
      [(string) $files['lost.pdf']->id(), 'lost.pdf', 'private://2026/lost.pdf'],
      [(string) $files['gone.pdf']->id(), 'gone.pdf', 'public://gone.pdf'],
    ], self::exported($report->export()));

    // The filter matches the file `uri`.
    self::assertSame(1, $report->entries(new Reports\ReportQuery('GONE'))->total());
    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.files_not_on_disk')->getRequirement('_permission'));
  }

  /**
   * Tests the Files not on disk page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. The report total is counted
   * without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\FilesNotOnDisk\FilesNotOnDisk::class);
    self::assertTrue($report->available());
    self::assertSame(1, $report->entries()->total());

    $path = '/admin/reports/file-audit/files-not-on-disk';
    $this->assertReportPage('auditfiles.files_not_on_disk', $path, ['File entities whose file is not in the site file systems', 'File ID', 'public://leaflet.pdf'], ['public://brochure.pdf'], [1, 2], [
      ['File', 'URI'],
      ['leaflet.pdf', 'public://leaflet.pdf'],
    ]);
    $this->assertReportPage('auditfiles.files_not_on_disk', self::filtered($path, 'type: media'), ['The file of every file entity is there.'], ['public://leaflet.pdf'], [1], [['File']]);
  }

  /**
   * Tests that the report lists nothing when the file of every file entity is on disk.
   */
  public function testNoFindings(): void {
    file_put_contents('public://brochure.pdf', 'brochure');
    $file = File::create(['uri' => 'public://brochure.pdf', 'filename' => 'brochure.pdf']);
    $file->setPermanent();
    $file->save();
    $this->build(['file']);

    self::assertSame(0, (new Reports\FilesNotOnDisk\FilesNotOnDisk($this->fileNodes()))->entries()->total());
  }

}
