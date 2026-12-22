<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\ReferencedNotUsed;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\ReferencedNotUsed\Pinto as ReferencedNotUsedPinto;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Untracked files report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\ReferencedNotUsed\Controller\ReferencedNotUsedController::class)]
#[Attributes\CoversClass(ReferencedNotUsedPinto\ReferencedNotUsedReport::class)]
#[Attributes\CoversClass(Reports\ReferencedNotUsed\ReferencedNotUsed::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReferencedNotUsedTest extends FileUsageReportTestBase {

  /**
   * Tests that the report lists the file entities that content references without usage.
   *
   * Each file is listed with the referrers. A file with both usage and a reference, or neither, is not listed. Only
   * graph administrators can view the report, and the report is never cached. The report says when the audited graph
   * does not have the source.
   */
  public function testReferencedNotUsed(): void {
    [, $unused, $manual, $leaflet] = $this->createReferences();
    $renderer = $this->container->get('renderer');

    // Without an audited graph, no graph that the report reads has the source. So the report links to the Graphs page.
    $build = $this->referencedNotUsed()();
    $html = (string) $renderer->renderInIsolation($build);
    self::assertStringContainsString('does not have the file usage source', $html);
    self::assertStringContainsString('<a href="/admin/config/graph/graphs">', $html);
    self::assertStringNotContainsString('<table', $html);

    $this->createSiteGraph();
    $this->build(['file', 'entity_test'], [...GraphSources::OWN, FileUsageSource::class]);

    $report = $this->referencedNotUsed()->report();
    self::assertNull($report->graph);
    self::assertSame([[(string) $leaflet->getFilename(), 'public://leaflet.pdf', 'Leaflet page']], $this->rows($report->table));
    $build = $report();
    $html = (string) $renderer->renderInIsolation($build);
    self::assertStringContainsString('<p>Files that content references but that Drupal records no usage of', $html);
    self::assertStringContainsString('href="/admin/graph/' . \urlencode(self::fileNode($leaflet)->value) . '"', $html);
    foreach ([$unused, $manual] as $file) {
      self::assertStringNotContainsString((string) $file->getFilename(), $html);
    }
    $export = $this->referencedNotUsed()->filtered()->export();
    self::assertSame([['File ID', 'File', 'URI', 'Used by'], [(string) $leaflet->id(), (string) $leaflet->getFilename(), 'public://leaflet.pdf', 'Leaflet page']], [$export->header(), ...$export->rows()]);

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.untracked_files')->getRequirement('_permission'));
    $page = $this->referencedNotUsed()();
    $cache = $page['#cache'] ?? NULL;
    self::assertIsArray($cache);
    self::assertSame(0, $cache['max-age'] ?? NULL);
  }

  /**
   * Tests the Untracked files page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. The report total is counted
   * without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\ReferencedNotUsed\ReferencedNotUsed::class);
    self::assertTrue($report->available());
    self::assertSame(1, $report->entries()->total());

    $path = '/admin/reports/file-audit/untracked-files';
    $this->assertReportPage('auditfiles.untracked_files', $path, ['Files that content references but that Drupal records no usage of', 'leaflet.pdf', 'Leaflet page'], ['stray.pdf'], [1, 2, 3], [['File', 'URI', 'Used by'], ['leaflet.pdf', 'public://leaflet.pdf', 'Leaflet page']]);
    $this->assertReportPage('auditfiles.untracked_files', self::filtered($path, 'uri: public://brochure.pdf'), ['Drupal records usage of every file content references.'], ['leaflet.pdf'], [1], [['File']]);
  }

  private function referencedNotUsed(): Reports\ReferencedNotUsed\Controller\ReferencedNotUsedController {
    $graphs = $this->graphs();

    return new Reports\ReferencedNotUsed\Controller\ReferencedNotUsedController(new Reports\ReferencedNotUsed\ReferencedNotUsed($this->fileNodes(), $graphs, $this->fileReferrers(), $this->container->get(Reports\EntityPages::class)), $graphs, $this->reportTable());
  }

}
