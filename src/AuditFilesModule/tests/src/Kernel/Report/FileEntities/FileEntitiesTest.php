<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\FileEntities;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\FileEntities\Pinto as FileEntitiesPinto;
use Drupal\file\Entity\File;
use Drupal\Tests\auditfiles\Kernel\Report\FileReportTestBase;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;

/**
 * Tests the File entities report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\FileEntities\Controller\FileEntitiesController::class)]
#[Attributes\CoversClass(Reports\FileEntities\FileEntities::class)]
#[Attributes\CoversClass(FileEntitiesPinto\FileEntitiesReport::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\CoversClass(Reports\EntityPages::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class FileEntitiesTest extends FileReportTestBase {

  /**
   * Tests that the File entities report lists every file entity.
   *
   * Each file entity links to the graph page. A file without a file entity is
   * not listed. Only graph administrators can view the report.
   */
  public function testFileEntities(): void {
    file_put_contents('public://brochure.pdf', 'brochure');
    file_put_contents('public://unused.txt', 'no file entity');
    foreach (['public://brochure.pdf', 'public://gone.pdf'] as $uri) {
      $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
      $file->setPermanent();
      $file->save();
    }
    $this->build(['file']);

    $controller = new Reports\FileEntities\Controller\FileEntitiesController(new Reports\FileEntities\FileEntities($this->fileNodes(), $this->container->get(Reports\EntityPages::class)), $this->reportTable());
    $table = $controller->report()->table;
    self::assertIsArray($table['#rows'] ?? NULL);
    $renderer = $this->container->get('renderer');
    $generator = $this->container->get('file_url_generator');
    // The page has the intro, then the table, and is never cached.
    $page = $controller();
    $html = (string) $renderer->renderInIsolation($page);
    self::assertStringContainsString('<p>Every file entity', $html);
    self::assertStringNotContainsString('public://unused.txt', $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);
    $rows = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      [$cell, $uriCell] = $row;
      self::assertIsArray($cell);
      self::assertIsArray($uriCell);
      self::assertIsArray($cell['data'] ?? NULL);
      self::assertIsArray($uriCell['data'] ?? NULL);
      $uri = \trim(\strip_tags((string) $renderer->renderInIsolation($uriCell['data'])));
      $html = (string) $renderer->renderInIsolation($cell['data']);
      self::assertStringContainsString('class="graph-node-link"', $html, $uri);
      // The label links to the file, which anyone can download from the public scheme.
      self::assertStringContainsString('<a href="' . $generator->generate($uri)->toString() . '">' . \basename($uri) . '</a>', $html, $uri);
      $rows[] = [\trim(\strip_tags($html)), $uri];
    }

    // In `uri` order, whether or not the file is on disk.
    self::assertSame([['brochure.pdf', 'public://brochure.pdf'], ['gone.pdf', 'public://gone.pdf']], $rows);
    // The export has the id, label and `uri` of each file entity.
    self::assertSame([
      ['File ID', 'File', 'URI'],
      ['1', 'brochure.pdf', 'public://brochure.pdf'],
      ['2', 'gone.pdf', 'public://gone.pdf'],
    ], self::exported($controller->filtered()->export()));
    // The export links each label to the file.
    [$cells] = \iterator_to_array($controller->filtered()->export()->cells(), FALSE);
    self::assertInstanceOf(Export\ExportLink::class, $cells[1]);
    self::assertSame($generator->generate('public://brochure.pdf')->setAbsolute()->toString(), $cells[1]->href());
    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.file_entities')->getRequirement('_permission'));
  }

  /**
   * Tests the File entities page, with the filter form, the Export actions and the exports.
   *
   * The page lists every file entity. Filtering by props keeps the matching entries, on the page and in the exports.
   * The report total is counted without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\FileEntities\FileEntities::class);
    self::assertTrue($report->available());
    self::assertSame(2, $report->entries()->total());

    $path = '/admin/reports/file-audit/file-entities';
    $this->assertReportPage('auditfiles.file_entities', $path, ['Every file entity', 'public://brochure.pdf', 'public://leaflet.pdf'], ['public://gone.pdf'], [1, 2], [
      ['File', 'URI'],
      ['brochure.pdf', 'public://brochure.pdf'],
      ['leaflet.pdf', 'public://leaflet.pdf'],
    ]);
    $this->assertReportPage('auditfiles.file_entities', self::filtered($path, 'uri: public://leaflet.pdf'), ['public://leaflet.pdf'], ['public://brochure.pdf'], [1], [['File'], ['leaflet.pdf']]);
    $this->assertReportPage('auditfiles.file_entities', self::filtered($path, 'type: media'), ['The graph has no file entities.'], ['public://brochure.pdf'], [1], [['File']]);
  }

}
