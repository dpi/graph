<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\OrphanedFiles;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\OrphanedFiles\Pinto as OrphanedFilesPinto;
use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\graph\Display\GraphEntities;
use Drupal\Tests\auditfiles\Kernel\Report\FileReportTestBase;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;
use function Safe\filemtime;
use function Safe\mkdir;

/**
 * Tests the Orphaned files report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\OrphanedFiles\Controller\OrphanedFilesController::class)]
#[Attributes\CoversClass(Reports\OrphanedFiles\OrphanedFiles::class)]
#[Attributes\CoversClass(OrphanedFilesPinto\OrphanedFilesReport::class)]
#[Attributes\CoversClass(Reports\ReportQuery::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class OrphanedFilesTest extends FileReportTestBase {

  /**
   * Tests that the Orphaned files report lists orphaned files.
   *
   * Only graph administrators can view the report.
   */
  public function testOrphanedFiles(): void {
    $directory = 'public://2026/10';
    $this->container->get('file_system')->prepareDirectory($directory, 1);
    file_put_contents('public://2026/10/brochure.pdf', 'brochure');
    $file = File::create(['uri' => 'public://2026/10/brochure.pdf', 'filename' => 'brochure.pdf']);
    $file->setPermanent();
    $file->save();
    file_put_contents('public://unused.txt', 'nobody links to me');
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    $this->build(['file']);

    $controller = new Reports\OrphanedFiles\Controller\OrphanedFilesController($this->orphanedFiles(), $this->container->get('date.formatter'), $this->reportTable());
    $table = $controller->report()->table;
    self::assertIsArray($table['#rows'] ?? NULL);
    $renderer = $this->container->get('renderer');
    // The page has the intro, then the table, and is never cached.
    $page = $controller();
    $html = (string) $renderer->renderInIsolation($page);
    self::assertStringContainsString('<p>Files that no file entity has', $html);
    self::assertStringContainsString('public://unused.txt', $html);
    self::assertSame(0, $page['#cache']['max-age'] ?? NULL);
    $uris = $links = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      $cell = $row[0] ?? NULL;
      self::assertIsArray($cell);
      self::assertIsArray($cell['data'] ?? NULL);
      // The file, after an icon that links to the graph page of the file.
      $html = (string) $renderer->renderInIsolation($cell['data']);
      $uri = \trim(\strip_tags($html));
      $uris[] = $uri;
      \preg_match_all('/<a href="([^"]+)" class="graph-node-link"/', $html, $icons);
      self::assertSame([Url::fromRoute('graph.node', ['subject' => (string) $this->fileSystems()->node($uri)?->id()])->toString()], $icons[1], $uri);
      $links[] = \preg_match('/<a href="([^"]+)">/', $html, $link) === 1 ? \html_entity_decode($link[1]) : NULL;
    }
    // Without the graph page route, a node has no graph page link.
    self::assertSame([], Reports\FileReportTable::nodeLink(NULL));

    self::assertSame(['private://stray/old.pdf', 'public://unused.txt'], $uris);
    // Drupal serves no orphaned private file, so such a file is not linked.
    self::assertNull($links[0]);
    self::assertSame($this->container->get('file_url_generator')->generate('public://unused.txt')->toString(), $links[1]);

    // The export has each file, the size in bytes, and when the file was modified.
    self::assertSame([
      ['File', 'Size (bytes)', 'Modified'],
      ['private://stray/old.pdf', 3, Export\ExportTable::time(filemtime('private://stray/old.pdf'))],
      ['public://unused.txt', 18, Export\ExportTable::time(filemtime('public://unused.txt'))],
    ], self::exported($this->orphanedFiles()->export()));
    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.orphaned_files')->getRequirement('_permission'));

    // Filtered by the file props, in the store query: one scheme, either of two schemes, or a scheme and a size.
    $filtered = fn (string $props): array => \array_map(
      static fn (Reports\OrphanedFiles\OrphanedFile $file): string => $file->uri,
      [...$this->orphanedFiles()->entries(new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => $props])->conditions()))],
    );
    self::assertSame(['private://stray/old.pdf'], $filtered('scheme: private'));
    self::assertSame(['private://stray/old.pdf', 'public://unused.txt'], $filtered('scheme: private, scheme: public'));
    self::assertSame(['public://unused.txt'], $filtered('fileSystem: local-file, size: 18'));
    self::assertSame([], $filtered('scheme: public, size: 3'));
    self::assertSame([['File'], ['private://stray/old.pdf']], self::exported($this->orphanedFiles()->export(new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => 'scheme: private'])->conditions())), [0]));

    // The report service counts the total without building the entries.
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $report = $this->container->get(Reports\OrphanedFiles\OrphanedFiles::class);
    self::assertTrue($report->available());
    self::assertSame(2, $report->entries()->total());
  }

  /**
   * Tests that the thumbnails of the Video Embed Field module are not orphaned files.
   *
   * The module downloads a thumbnail of each video to `video_thumbnails`, and no file entity has the thumbnail. The
   * module downloads a deleted thumbnail again.
   */
  public function testVideoThumbnails(): void {
    $this->enableModules(['image', 'video_embed_field']);
    mkdir('public://video_thumbnails');
    file_put_contents('public://video_thumbnails/dQw4w9WgXcQ.jpg', 'thumbnail');
    file_put_contents('public://unused.txt', 'nobody links to me');
    $this->build(['file']);

    self::assertSame(
      ['public://unused.txt'],
      \array_map(static fn (Reports\OrphanedFiles\OrphanedFile $file): string => $file->uri, [...$this->orphanedFiles()->entries()]),
    );
  }

  /**
   * Tests that a report filters and pages the entries.
   *
   * The entries are filtered by `uri`, ignoring case. The report has a page of the entries, and the total of every
   * page.
   */
  public function testFilterAndPager(): void {
    foreach (['a.txt', 'b.txt', 'c.pdf'] as $name) {
      file_put_contents('public://' . $name, $name);
    }
    $this->build(['file']);
    $report = $this->orphanedFiles();
    $uris = static fn (iterable $files): array => \array_map(static fn (Reports\OrphanedFiles\OrphanedFile $file): string => $file->uri, [...$files]);

    $files = $report->entries();
    self::assertSame(['public://a.txt', 'public://b.txt', 'public://c.pdf'], $uris($files));
    self::assertSame(3, $files->total());
    self::assertCount(3, $files);

    // Counted without building the entries, then built.
    $files = $report->entries(new Reports\ReportQuery(search: '.TXT'));
    self::assertCount(2, $files);
    self::assertSame(2, $files->total());
    self::assertSame(['public://a.txt', 'public://b.txt'], $uris($files));

    // The second page of two has the last file of three. The page is counted before and after the entries are built.
    $files = $report->entries(Reports\ReportQuery::page(1, 2));
    self::assertCount(1, $files);
    self::assertSame(3, $files->total());
    self::assertSame(['public://c.pdf'], $uris($files));
    self::assertCount(1, $files);
    self::assertCount(0, $report->entries(Reports\ReportQuery::page(2, 2)));

    // A report page lists the `items-per-page` setting. The number is 50 without the config, then the config value.
    self::assertSame(['public://a.txt', 'public://b.txt', 'public://c.pdf'], $uris($this->reportTable()->entries($report, new Reports\PropsFilter())));
    self::assertSame(50, $this->container->get('pager.manager')->getPager()?->getLimit());
    $this->config('auditfiles.settings')->set('items-per-page', 2)->save();
    self::assertSame(['public://a.txt', 'public://b.txt'], $uris($this->reportTable()->entries($report, new Reports\PropsFilter())));
    $pager = $this->container->get('pager.manager')->getPager();
    self::assertSame(2, $pager?->getLimit());
    self::assertSame(2, $pager->getTotalPages());

    // The export has every entry that the filter selects, whatever the items per page.
    self::assertSame([['File'], ['public://a.txt'], ['public://b.txt'], ['public://c.pdf']], self::exported($report->export(), [0]));
    self::assertSame([['File'], ['public://a.txt'], ['public://b.txt']], self::exported($report->export(new Reports\ReportQuery(search: '.TXT')), [0]));
  }

  private function orphanedFiles(): Reports\OrphanedFiles\OrphanedFiles {
    return new Reports\OrphanedFiles\OrphanedFiles($this->fileNodes(), $this->container->get(GraphEntities::class));
  }

}
