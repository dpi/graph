<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\UsedNotReferenced;

use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UsedNotReferenced\Pinto as UsedNotReferencedPinto;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Stale usage report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\UsedNotReferenced\Controller\UsedNotReferencedController::class)]
#[Attributes\CoversClass(UsedNotReferencedPinto\UsedNotReferencedReport::class)]
#[Attributes\CoversClass(Reports\UsedNotReferenced\UsedNotReferenced::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class UsedNotReferencedTest extends FileUsageReportTestBase {

  /**
   * Tests that the report lists the file entities with usage that no content references.
   *
   * A file with both usage and a reference, or neither, is not listed. Only graph administrators can view the report.
   * The report says when the audited graph does not have the source.
   */
  public function testUsedNotReferenced(): void {
    [$used] = $this->createReferences();
    $renderer = $this->container->get('renderer');

    // Without an audited graph, no graph that the report reads has the source. So the report links to the Graphs page.
    $build = $this->usedNotReferenced()();
    $html = (string) $renderer->renderInIsolation($build);
    self::assertStringContainsString('does not have the file usage source', $html);
    self::assertStringContainsString('<a href="/admin/config/graph/graphs">', $html);
    self::assertStringNotContainsString('<table', $html);

    $this->createSiteGraph();
    $this->build(['file', 'entity_test'], [...GraphSources::OWN, FileUsageSource::class]);

    $report = $this->usedNotReferenced()->report();
    self::assertNull($report->graph);
    self::assertSame([[(string) $used->getFilename(), 'public://brochure.pdf', 'File usage']], $this->rows($report->table));
    $build = $report();
    $html = (string) $renderer->renderInIsolation($build);
    self::assertStringContainsString('<p>Files that Drupal records usage of but that no content references', $html);
    self::assertStringContainsString('href="/admin/graph/' . \urlencode(self::fileNode($used)->value) . '"', $html);
    self::assertStringContainsString('href="/admin/graph/' . \urlencode(FileUsageNode::of((string) $used->id())->id()->value) . '"', $html);
    $export = $this->usedNotReferenced()->filtered()->export();
    self::assertSame([['File ID', 'File', 'URI'], [(string) $used->id(), (string) $used->getFilename(), 'public://brochure.pdf']], [$export->header(), ...$export->rows()]);

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.stale_usage')->getRequirement('_permission'));
  }

  /**
   * Tests the Stale usage page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. The report total is counted
   * without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\UsedNotReferenced\UsedNotReferenced::class);
    self::assertTrue($report->available());
    self::assertSame(1, $report->entries()->total());

    $path = '/admin/reports/file-audit/stale-usage';
    $this->assertReportPage('auditfiles.stale_usage', $path, ['Files that Drupal records usage of but that no content references', 'brochure.pdf'], ['leaflet.pdf'], [1, 2], [['File', 'URI'], ['brochure.pdf', 'public://brochure.pdf']]);
    $this->assertReportPage('auditfiles.stale_usage', self::filtered($path, 'uri: public://stray.pdf'), ['Content references every file Drupal records usage of.'], ['brochure.pdf'], [1], [['File']]);
  }

  private function usedNotReferenced(): Reports\UsedNotReferenced\Controller\UsedNotReferencedController {
    $graphs = $this->graphs();

    return new Reports\UsedNotReferenced\Controller\UsedNotReferencedController(new Reports\UsedNotReferenced\UsedNotReferenced($this->fileNodes(), $graphs, $this->container->get(Reports\EntityPages::class)), $graphs, $this->reportTable());
  }

}
