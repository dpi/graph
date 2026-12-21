<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Url;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\ErrorHandler\BufferingLogger;

/**
 * Tests the report pages and the exports of a graph that was never built.
 *
 * The audited graph has no schema until the graph is built, so the graph cannot be read. Each report page shows a
 * message in place of the report. Each export redirects to the report page with an error message.
 */
#[Attributes\CoversClass(Reports\Controller\FileReportControllerBase::class)]
#[Attributes\CoversClass(Export\Controller\ExportController::class)]
#[Attributes\CoversClass(Export\ExportTable::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class UnbuiltGraphTest extends KernelTestBase {

  use ReportPageTrait;
  use UserCreationTrait;

  private const UNREADABLE = 'The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.';

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'pinto',
    'graph',
    'auditfiles',
  ];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installConfig(['system', 'file', 'image', 'media', 'graph', 'auditfiles']);
    // The audited graph is built into the container (AuditfilesServiceProvider), as when the module is installed.
    $this->container->get('kernel')->rebuildContainer();
    $this->container->get('router.builder')->rebuild();
    $this->setUpCurrentUser([], ['access file audit reports']);
  }

  /**
   * Tests that each report page shows a message when the graph cannot be read.
   *
   * The error of each page is logged.
   */
  public function testReportPages(): void {
    $log = new BufferingLogger();
    $this->container->get('logger.channel.auditfiles')->addLogger($log);
    foreach (self::reports() as $report) {
      $html = $this->page(Url::fromRoute($report->route())->toString());
      self::assertStringContainsString(self::UNREADABLE, $html, $report->value);
    }
    $messages = \array_column($log->cleanLogs(), 1);
    self::assertCount(\count(self::reports()), $messages);
    self::assertSame(['The report of @controller could not read the graph: @message'], \array_unique($messages) |> \array_values(...));
  }

  /**
   * Tests that each export redirects to the report page when the graph cannot be read.
   *
   * The redirect keeps the query of the export, and the report page shows an error message. The error of each export
   * is logged.
   */
  public function testExports(): void {
    $log = new BufferingLogger();
    $this->container->get('logger.channel.auditfiles')->addLogger($log);
    foreach (self::reports() as $report) {
      $page = Url::fromRoute($report->route())->toString();
      $response = $this->request($page . '/export/csv?search=photo');
      self::assertSame(302, $response->getStatusCode(), $report->value);
      self::assertSame($page . '?search=photo', $response->headers->get('Location'), $report->value);
    }
    // The messenger shows a message once, however many times the message is added.
    $messages = $this->container->get('messenger')->messagesByType('error');
    self::assertSame(['The report cannot be exported, because the graph cannot be read.'], \array_map(\strval(...), $messages));
    self::assertCount(\count(self::reports()), $log->cleanLogs());
  }

  /**
   * Gets the reports that read the graph.
   *
   * The Webform files report reads no graph without the webform module.
   *
   * @return list<\Drupal\auditfiles\AuditReport>
   *   The reports.
   */
  private static function reports(): array {
    return \array_values(\array_filter(AuditReport::cases(), static fn(AuditReport $report): bool => $report !== AuditReport::WebformFiles));
  }

}
