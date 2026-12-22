<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\ManagedNotUsed;

use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\ManagedNotUsed\Pinto as ManagedNotUsedPinto;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Unused files report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\ManagedNotUsed\Controller\ManagedNotUsedController::class)]
#[Attributes\CoversClass(ManagedNotUsedPinto\ManagedNotUsedReport::class)]
#[Attributes\CoversClass(Reports\ManagedNotUsed\ManagedNotUsed::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class ManagedNotUsedTest extends FileUsageReportTestBase {

  /**
   * Tests that the report lists the file entities without usage.
   *
   * Only graph administrators can view the report, and the report is never cached.
   */
  public function testManagedNotUsed(): void {
    $this->createSiteGraph();
    [$used, $unused] = $this->files();
    $this->build(['file'], [...GraphSources::OWN, FileUsageSource::class]);

    $report = $this->managedNotUsed()->report();
    self::assertNull($report->graph);
    self::assertSame([[(string) $unused->getFilename(), 'public://stray.pdf']], $this->rows($report->table));
    $build = $report();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('<p>Files with a file entity that Drupal records no usage of', $html);
    self::assertStringContainsString('href="/admin/graph/' . \urlencode(self::fileNode($unused)->value) . '"', $html);
    self::assertStringNotContainsString((string) $used->getFilename(), $html);
    $export = $this->managedNotUsed()->filtered()->export();
    self::assertSame([['File ID', 'File', 'URI'], [(string) $unused->id(), (string) $unused->getFilename(), 'public://stray.pdf']], [$export->header(), ...$export->rows()]);

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.unused_files')->getRequirement('_permission'));
    $page = $this->managedNotUsed()();
    $cache = $page['#cache'] ?? NULL;
    self::assertIsArray($cache);
    self::assertSame(0, $cache['max-age'] ?? NULL);
  }

  /**
   * Tests the report when the audited graph does not have the source.
   *
   * The report says so, and links to the audited graph form, instead of listing files.
   */
  public function testNoSource(): void {
    $this->buildWithoutSource();
    $controller = $this->managedNotUsed();
    $build = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('does not have the file usage source', $html);
    self::assertStringContainsString('<a href="/admin/config/graph/graphs/content">', $html);
    self::assertStringNotContainsString('<table', $html);
    // The export has the columns, and no rows.
    self::assertSame([], [...$controller->filtered()->export()->rows()]);
  }

  /**
   * Tests the Unused files page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. The report total is counted
   * without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\ManagedNotUsed\ManagedNotUsed::class);
    self::assertTrue($report->available());
    self::assertSame(2, $report->entries()->total());

    $path = '/admin/reports/file-audit/unused-files';
    $this->assertReportPage('auditfiles.unused_files', $path, ['Files with a file entity that Drupal records no usage of', 'leaflet.pdf', 'stray.pdf'], ['brochure.pdf', 'does not have the file usage source'], [1, 2], [
      ['File', 'URI'],
      ['leaflet.pdf', 'public://leaflet.pdf'],
      ['stray.pdf', 'public://stray.pdf'],
    ]);
    $this->assertReportPage('auditfiles.unused_files', self::filtered($path, 'uri: public://stray.pdf'), ['stray.pdf'], ['leaflet.pdf'], [1, 2], [['File', 'URI'], ['stray.pdf', 'public://stray.pdf']]);
  }

  private function managedNotUsed(): Reports\ManagedNotUsed\Controller\ManagedNotUsedController {
    $graphs = $this->graphs();

    return new Reports\ManagedNotUsed\Controller\ManagedNotUsedController(new Reports\ManagedNotUsed\ManagedNotUsed($this->fileNodes(), $graphs, $this->container->get(Reports\EntityPages::class)), $graphs, $this->reportTable());
  }

}
