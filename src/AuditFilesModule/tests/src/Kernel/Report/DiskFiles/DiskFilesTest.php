<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\DiskFiles;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\DiskFiles\Pinto as DiskFilesPinto;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\graph\Display\GraphEntities;
use Drupal\Tests\auditfiles\Kernel\Report\FileReportTestBase;
use PHPUnit\Framework\Attributes;
use Symfony\Component\HttpFoundation\Request;
use function Safe\file_put_contents;
use function Safe\filemtime;
use function Safe\mkdir;

/**
 * Tests the Files on disk report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\DiskFiles\Controller\DiskFilesController::class)]
#[Attributes\CoversClass(Reports\DiskFiles\DiskFiles::class)]
#[Attributes\CoversClass(DiskFilesPinto\DiskFilesReport::class)]
#[Attributes\CoversClass(Reports\DiskFiles\DiskFileFilter::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class DiskFilesTest extends FileReportTestBase {

  /**
   * Tests that the Files on disk report lists the files on disk.
   *
   * The report lists every file on disk, or the subdirectories and files of one
   * directory, of a kind of file system. Only graph administrators can view the
   * report.
   */
  public function testDiskFiles(): void {
    $directory = 'public://2026/10';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
    file_put_contents('public://2026/10/brochure.pdf', 'brochure');
    file_put_contents('public://2026/hero.jpg', 'hero');
    file_put_contents('public://unused.txt', 'unused');
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    // A file entity of a file not on disk, which the report does not list.
    foreach (['public://2026/10/brochure.pdf', 'public://gone.pdf'] as $uri) {
      $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
      $file->setPermanent();
      $file->save();
    }
    $this->build(['file']);
    $renderer = $this->container->get('renderer');

    // Every file, in uri order, with the file system, size, and whether a file
    // entity has the file.
    $report = $this->diskFiles([]);
    self::assertSame([
      ['private://stray/old.pdf', 'Local', '3 bytes', 'No'],
      ['public://2026/10/brochure.pdf', 'Local', '8 bytes', 'Yes'],
      ['public://2026/hero.jpg', 'Local', '4 bytes', 'No'],
      ['public://unused.txt', 'Local', '6 bytes', 'No'],
    ], $this->rows($report->table, [0, 1, 2, 4]));
    self::assertSame([], $report->directories);
    self::assertSame([], $report->trail);
    $page = (new Reports\DiskFiles\Controller\DiskFilesController($this->diskFilesReport(), $this->container->get('date.formatter'), $this->reportTable()))(Request::create('/admin/reports/file-audit/files'));
    $html = (string) $renderer->renderInIsolation($page);
    self::assertStringContainsString('<p>Files in the site file systems', $html);
    self::assertStringNotContainsString('public://gone.pdf', $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);
    // Each filter link fetches the main content of the page (htmx), replaces
    // the report with the report from the response, and pushes the filter URL.
    // The current filter is not a link. The pager links are boosted.
    self::assertStringContainsString('<div id="' . DiskFilesPinto\DiskFilesReport::ID . '">', $html);
    $url = DiskFilesPinto\DiskFilesReport::url((new Reports\DiskFiles\DiskFileFilter())->withByDirectory(TRUE))->toString();
    self::assertSame([
      'data-hx-get' => $url,
      'data-hx-drupal-only-main-content' => TRUE,
      'data-hx-select' => '#' . DiskFilesPinto\DiskFilesReport::ID,
      'data-hx-target' => '#' . DiskFilesPinto\DiskFilesReport::ID,
      'data-hx-swap' => 'outerHTML ignoreTitle:true',
      'data-hx-push-url' => $url,
    ], DiskFilesPinto\DiskFilesReport::htmx((new Reports\DiskFiles\DiskFileFilter())->withByDirectory(TRUE)));
    self::assertStringContainsString('data-hx-get="' . $url . '"', $html);
    self::assertSame(4, \substr_count($html, 'data-hx-get='), 'By directory and each kind of file system: every file and all file systems are the current filters, which are no links');
    self::assertContains('core/drupal.htmx', $page['#attached']['library'] ?? []);
    $attributes = $report->pager['#attributes'] ?? NULL;
    self::assertIsArray($attributes);
    self::assertSame('true', $attributes['data-hx-boost'] ?? NULL);

    // Of one kind of file system.
    self::assertSame([], $this->rows($this->diskFiles(['file-system' => 'flysystem'])->table, [0]));
    self::assertCount(4, $this->rows($this->diskFiles(['file-system' => 'local'])->table, [0]));

    // By directory without a scheme, the report lists each scheme with the
    // files below, and no table of files.
    $report = $this->diskFiles(['mode' => 'directory']);
    self::assertSame([['private://', '1', '3 bytes'], ['public://', '3', '18 bytes']], $this->rows($report->directories, [0, 1, 2]));
    self::assertSame([], $report->table);

    // The root of a scheme lists the subdirectories, and the files directly in
    // the root, by name.
    $report = $this->diskFiles(['mode' => 'directory', 'scheme' => 'public']);
    self::assertSame([['2026', '2', '12 bytes']], $this->rows($report->directories, [0, 1, 2]));
    self::assertSame([['unused.txt']], $this->rows($report->table, [0]));

    // In a directory, each subdirectory links to the subdirectory.
    $report = $this->diskFiles(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026']);
    self::assertSame([['10', '1', '8 bytes']], $this->rows($report->directories, [0, 1, 2]));
    self::assertSame([['hero.jpg']], $this->rows($report->table, [0]));
    $url = self::directoryUrl($report->directories);
    self::assertSame(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026/10'], $url->getOption('query'));
    $attributes = $url->getOption('attributes');
    self::assertIsArray($attributes);
    self::assertSame(DiskFilesPinto\DiskFilesReport::url(Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026/10']))->toString(), $attributes['data-hx-get'] ?? NULL);
    // The trail has the schemes, the scheme, then the directory, which is not linked.
    $trail = $report->trail;
    $trail = (string) $renderer->renderInIsolation($trail);
    \preg_match_all('/<li[^>]*>(.*?)<\/li>/s', $trail, $items);
    self::assertSame(['Schemes', 'public://', '2026'], \array_map(static fn(string $item): string => \trim(\strip_tags($item)), $items[1]));
    self::assertStringContainsString('aria-current="page"', $trail);

    // A directory without subdirectories.
    $report = $this->diskFiles(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026/10']);
    self::assertSame([], $report->directories);
    self::assertSame([['brochure.pdf']], $this->rows($report->table, [0]));

    // Filtered by the file props, the subdirectories count the matching files, the table lists the matching files, and
    // each link keeps the filter.
    $report = $this->diskFiles(['mode' => 'directory', 'scheme' => 'public', 'props' => 'size: 8']);
    self::assertSame([['2026', '1', '8 bytes']], $this->rows($report->directories, [0, 1, 2]));
    self::assertSame([], $this->rows($report->table, [0]));
    $url = self::directoryUrl($report->directories);
    self::assertSame(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026', 'props' => 'size: 8'], $url->getOption('query'));
    // Rendered from a copy, because the renderer takes the array by reference, and the report properties are read
    // only.
    foreach ([$report->filters, $report->trail] as $links) {
      self::assertStringContainsString('props=size%3A%208', (string) $renderer->renderInIsolation($links));
    }
    $report = $this->diskFiles(['props' => 'size: 6, size: 8']);
    self::assertSame([['public://2026/10/brochure.pdf'], ['public://unused.txt']], $this->rows($report->table, [0]));

    // The export has the files that the request filter selects. By directory, the export has the files directly in
    // the directory.
    $controller = new Reports\DiskFiles\Controller\DiskFilesController($this->diskFilesReport(), $this->container->get('date.formatter'), $this->reportTable());
    $filtered = static fn(array $query): Reports\DiskFiles\DiskFiles => $controller->filtered(Reports\DiskFiles\DiskFileFilter::fromQuery($query));
    self::assertSame([
      ['File', 'File system', 'Size (bytes)', 'Modified', 'File entity'],
      ['public://2026/hero.jpg', 'Local', 4, Export\ExportTable::time(filemtime('public://2026/hero.jpg')), 'No'],
    ], self::exported($filtered(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026'])->export()));
    self::assertSame([
      ['File', 'File entity'],
      ['private://stray/old.pdf', 'No'],
      ['public://2026/10/brochure.pdf', 'Yes'],
      ['public://2026/hero.jpg', 'No'],
      ['public://unused.txt', 'No'],
    ], self::exported($filtered(['file-system' => 'local'])->export(), [0, 4]));
    self::assertSame([['File']], self::exported($filtered(['file-system' => 'flysystem'])->export(), [0]));
    // By directory without a scheme, the export has no file.
    self::assertSame([['File']], self::exported($filtered(['mode' => 'directory'])->export(), [0]));

    // A directory that goes above the scheme root becomes the root of the scheme.
    self::assertSame([['unused.txt']], $this->rows($this->diskFiles(['mode' => 'directory', 'scheme' => 'public', 'directory' => '../2026'])->table, [0]));

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.disk_files')->getRequirement('_permission'));

    // The report service counts the total without building the entries.
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $report = $this->container->get(Reports\DiskFiles\DiskFiles::class);
    self::assertTrue($report->available());
    self::assertSame(4, $report->entries()->total());
  }

  /**
   * Renders the Files on disk report for a request with a query.
   *
   * @param array<string, string> $query
   *   The query.
   */
  private function diskFiles(array $query): DiskFilesPinto\DiskFilesReport {
    $requestStack = $this->container->get('request_stack');
    $request = Request::create('/admin/reports/file-audit/files', 'GET', $query);
    // The session of the test, which the teardown reads from the current request.
    $request->setSession($requestStack->getSession());
    $requestStack->push($request);

    return (new Reports\DiskFiles\Controller\DiskFilesController($this->diskFilesReport(), $this->container->get('date.formatter'), $this->reportTable()))->report(Reports\DiskFiles\DiskFileFilter::fromQuery($query));
  }

  private function diskFilesReport(): Reports\DiskFiles\DiskFiles {
    return new Reports\DiskFiles\DiskFiles($this->fileNodes(), $this->container->get(GraphEntities::class));
  }

  /**
   * Gets the URL of the first subdirectory in the table of subdirectories.
   *
   * @param array<string, mixed> $directories
   *   The table of subdirectories.
   */
  private static function directoryUrl(array $directories): Url {
    $rows = $directories['#rows'] ?? NULL;
    self::assertIsArray($rows);
    $row = $rows[0] ?? NULL;
    self::assertIsArray($row);
    $cell = $row[0] ?? NULL;
    self::assertIsArray($cell);
    $data = $cell['data'] ?? NULL;
    self::assertIsArray($data);
    $link = $data[1] ?? NULL;
    self::assertIsArray($link);
    $url = $link['#url'] ?? NULL;
    self::assertInstanceOf(Url::class, $url);

    return $url;
  }

}
