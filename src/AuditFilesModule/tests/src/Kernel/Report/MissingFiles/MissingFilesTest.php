<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\MissingFiles;

use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MissingFiles\Pinto as MissingFilesPinto;
use Drupal\Core\Url;
use Drupal\node\Entity\Node;
use Drupal\Tests\auditfiles\Kernel\Report\FileReportTestBase;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;

/**
 * Tests the Broken file links report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\MissingFiles\Controller\MissingFilesController::class)]
#[Attributes\CoversClass(Reports\MissingFiles\MissingFiles::class)]
#[Attributes\CoversClass(MissingFilesPinto\MissingFilesReport::class)]
#[Attributes\CoversClass(Reports\FileReferrers::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class MissingFilesTest extends FileReportTestBase {

  /**
   * Tests that the Broken file links report lists the missing files.
   *
   * The report lists the files that a page links to and that are not on disk.
   * Each file links to the graph page, with the page that uses the file. Only
   * graph administrators can view the report.
   */
  public function testMissingFiles(): void {
    $this->createBodyField();
    file_put_contents('public://there.pdf', 'there');
    $generator = $this->container->get('file_url_generator');
    $page = Node::create([
      'type' => 'page',
      'title' => 'Linking',
      'body' => [
        'value' => \sprintf(
          '<a href="%s">There</a><a href="%s">Gone</a><video src="%s"></video>',
          $generator->generateString('public://there.pdf'),
          $generator->generateString('public://gone.pdf'),
          $generator->generateString('public://2026/clip.mp4'),
        ),
        'format' => 'full_html',
      ],
    ]);
    $page->save();
    $this->build(['file', 'node']);
    // An entity that uses a file is listed when the account can view the entity.
    $this->createUser();
    $this->setUpCurrentUser([], ['access content']);

    $controller = new Reports\MissingFiles\Controller\MissingFilesController(new Reports\MissingFiles\MissingFiles($this->fileNodes(), $this->fileReferrers()), $this->reportTable());
    $table = $controller->report()->table;
    self::assertIsArray($table['#rows'] ?? NULL);
    $renderer = $this->container->get('renderer');
    // The page has the intro, then the table, and is never cached.
    $report = $controller();
    $html = (string) $renderer->renderInIsolation($report);
    self::assertStringContainsString('<p>Files that content links to but that are not in the site file systems', $html);
    self::assertStringContainsString('public://gone.pdf', $html);
    self::assertSame(0, $report['#cache']['max-age'] ?? NULL);
    $graphOf = static fn (string $id): string => Url::fromRoute('graph.node', ['subject' => $id])->toString();
    $uris = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      [$file, $from] = $row;
      self::assertIsArray($file);
      self::assertIsArray($file['data'] ?? NULL);
      self::assertIsArray($from);
      self::assertIsArray($from['data'] ?? NULL);
      // The file, after an icon that links to the graph page of the file. Then
      // the page, after an icon that links to the graph page of the page.
      $html = (string) $renderer->renderInIsolation($file['data']);
      $uri = \trim(\strip_tags($html));
      $uris[] = $uri;
      \preg_match_all('/<a href="([^"]+)" class="graph-node-link"/', $html, $icons);
      self::assertSame([$graphOf((string) $this->fileSystems()->node($uri)?->id())], $icons[1], $uri);
      $html = (string) $renderer->renderInIsolation($from['data']);
      \preg_match_all('/<a href="([^"]+)" class="graph-node-link"/', $html, $icons);
      self::assertSame([$graphOf(self::nodeId($page)->value)], $icons[1], $uri);
      self::assertStringContainsString('<a href="' . $page->toUrl()->toString() . '" hreflang="en">Linking</a>', $html, $uri);
    }

    self::assertSame(['public://2026/clip.mp4', 'public://gone.pdf'], $uris);
    // The export has each file, and the label of the referrer that uses the file.
    self::assertSame([
      ['File', 'Used by'],
      ['public://2026/clip.mp4', 'Linking'],
      ['public://gone.pdf', 'Linking'],
    ], self::exported($controller->filtered()->export()));
    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.broken_file_links')->getRequirement('_permission'));
  }

  /**
   * Tests the Broken file links page, with the filter form, the Export actions and the exports.
   *
   * The page lists the findings of the report. Filtering by props keeps the matching entries, on the page and in the
   * exports. The report total is counted without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\MissingFiles\MissingFiles::class);
    self::assertTrue($report->available());
    self::assertSame(2, $report->entries()->total());

    $path = '/admin/reports/file-audit/broken-file-links';
    $this->assertReportPage('auditfiles.broken_file_links', $path, ['Files that content links to but that are not in the site file systems', 'public://2026/clip.mp4', 'public://gone.pdf', 'Linking'], ['public://brochure.pdf'], [0, 1], [
      ['File', 'Used by'],
      ['public://2026/clip.mp4', 'Linking'],
      ['public://gone.pdf', 'Linking'],
    ]);
    $this->assertReportPage('auditfiles.broken_file_links', self::filtered($path, 'uri: public://gone.pdf'), ['public://gone.pdf'], ['public://2026/clip.mp4'], [0], [['File'], ['public://gone.pdf']]);
    $this->assertReportPage('auditfiles.broken_file_links', self::filtered($path, 'scheme: private'), ['Every file content links to is there.'], ['public://gone.pdf'], [0], [['File']]);
  }

}
