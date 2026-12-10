<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\UsedNotManaged;

use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UsedNotManaged\Pinto as UsedNotManagedPinto;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Dangling usage report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\UsedNotManaged\Controller\UsedNotManagedController::class)]
#[Attributes\CoversClass(UsedNotManagedPinto\UsedNotManagedReport::class)]
#[Attributes\CoversClass(Reports\UsedNotManaged\UsedNotManaged::class)]
#[Attributes\CoversClass(Reports\FileReportTable::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class UsedNotManagedTest extends FileUsageReportTestBase {

  /**
   * Tests that the report lists the file ids with usage and no file entity.
   *
   * Only graph administrators can view the report.
   */
  public function testUsedNotManaged(): void {
    $this->createSiteGraph();
    $this->files();
    $this->build(['file'], [...GraphSources::OWN, FileUsageSource::class]);

    $report = $this->usedNotManaged()->report();
    self::assertNull($report->graph);
    self::assertSame([[self::UNMANAGED, 'File usage']], $this->rows($report->table));
    $build = $report();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('<p>File ids that Drupal records usage of but that no file entity has', $html);
    self::assertStringContainsString('href="/admin/graph/' . \urlencode(FileUsageNode::of(self::UNMANAGED)->id()->value) . '"', $html);
    $export = $this->usedNotManaged()->filtered()->export();
    self::assertSame([['File ID'], [self::UNMANAGED]], [$export->header(), ...$export->rows()]);

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.dangling_usage')->getRequirement('_permission'));
  }

  /**
   * Tests the report when the audited graph does not have the source.
   *
   * The report says so, and links to the audited graph form, instead of listing files.
   */
  public function testNoSource(): void {
    $this->buildWithoutSource();
    $controller = $this->usedNotManaged();
    $build = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('does not have the file usage source', $html);
    self::assertStringContainsString('<a href="/admin/config/graph/graphs/content">', $html);
    self::assertStringNotContainsString('<table', $html);
    // The export has the columns, and no rows.
    self::assertSame([], [...$controller->filtered()->export()->rows()]);
  }

  /**
   * Tests the Dangling usage page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports. The report total is counted
   * without building the entries.
   */
  public function testPage(): void {
    $this->createPageSite();
    $report = $this->container->get(Reports\UsedNotManaged\UsedNotManaged::class);
    self::assertTrue($report->available());
    self::assertSame(1, $report->entries()->total());

    $path = '/admin/reports/file-audit/dangling-usage';
    $this->assertReportPage('auditfiles.dangling_usage', $path, ['File ids that Drupal records usage of but that no file entity has', self::UNMANAGED], [], [0], [['File ID'], [self::UNMANAGED]]);
    // The listed node is the node of the file entity that does not exist.
    $this->assertReportPage('auditfiles.dangling_usage', self::filtered($path, 'type: file'), [self::UNMANAGED], [], [0], [['File ID'], [self::UNMANAGED]]);
    $this->assertReportPage('auditfiles.dangling_usage', self::filtered($path, 'type: media'), ['Every file Drupal records usage of has a file entity.'], [], [0], [['File ID']]);
  }

  private function usedNotManaged(): Reports\UsedNotManaged\Controller\UsedNotManagedController {
    $graphs = $this->graphs();

    return new Reports\UsedNotManaged\Controller\UsedNotManagedController(new Reports\UsedNotManaged\UsedNotManaged($this->fileNodes(), $graphs), $graphs, $this->reportTable());
  }

}
