<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\Controller\FileAuditDiagramController;
use Drupal\auditfiles\DiagramRequests;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests splitting the File audit diagram data into requests.
 *
 * The cache has the last time of each part of the diagram data. A slow part is alone in a request. The fast parts are
 * packed into requests. The parts without a time are split into requests of four parts.
 */
#[Attributes\CoversClass(DiagramRequests::class)]
#[Attributes\CoversClass(FileAuditDiagramController::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class DiagramRequestsTest extends KernelTestBase {

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'pinto',
    'graph',
    'auditfiles',
  ];

  /**
   * The checks of the diagram, in the order of the cases.
   *
   * @var list<string>
   */
  private array $checks;

  /**
   * The count part of each record, in the order of the records.
   *
   * @var list<string>
   */
  private array $counts;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installConfig(['system', 'file', 'graph', 'auditfiles']);
    $this->checks = \array_filter(AuditReport::cases(), static fn(AuditReport $report): bool => $report->isCheck())
      |> (static fn(array $checks): array => \array_column($checks, 'value'));
    $this->counts = \array_map(DiagramRequests::count(...), Reports\FileReports::RECORDS);
  }

  /**
   * Tests that the parts without a time are split into requests of four parts.
   */
  public function testNoTimes(): void {
    self::assertSame(\array_chunk([...$this->counts, ...$this->checks], 4), $this->diagramRequests()->requests());
  }

  /**
   * Tests packing the fast parts.
   *
   * The references count is slow, so the references count is alone in a request. The fast parts are packed slowest first, into the first
   * request with room for the time of the part. Each request has up to 0.5 seconds of fast parts.
   */
  public function testPacked(): void {
    $seconds = \array_fill_keys([...$this->counts, ...$this->checks], 1 / 128);
    $seconds['count:references'] = 2.0;
    $seconds['orphaned-files'] = 0.375;
    $seconds['files-not-on-disk'] = 0.25;
    $seconds['broken-file-links'] = 0.125;
    $this->diagramRequests()->record($seconds);

    $rest = \array_values(\array_diff([...$this->counts, ...$this->checks], ['count:references', 'orphaned-files', 'broken-file-links']));
    self::assertSame([['count:references'], ['orphaned-files', 'broken-file-links'], $rest], $this->diagramRequests()->requests());
  }

  /**
   * Tests that the time of a part is the last time, and that measure() stores the time.
   */
  public function testLastTime(): void {
    $diagramRequests = $this->diagramRequests();

    $diagramRequests->record(['count:disk' => 0.125]);
    self::assertSame(['count:disk'], \array_last($diagramRequests->requests()));
    // One slow time makes the part slow.
    $diagramRequests->record(['count:disk' => 1.0]);
    self::assertSame(['count:disk'], \array_first($diagramRequests->requests()));

    // The work takes no time, so the part is fast again.
    self::assertSame('result', $diagramRequests->measure('count:disk', static fn(): string => 'result'));
    self::assertSame(['count:disk'], \array_last($diagramRequests->requests()));
  }

  /**
   * Tests that the cache tag is invalidated only when the listed requests are out of date.
   *
   * The requests are out of date when the new times need fewer requests, or when a request with several parts became
   * slow. A different order of the same requests does not invalidate the tag.
   */
  public function testInvalidated(): void {
    $cache = $this->container->get('cache.default');
    $diagramRequests = $this->diagramRequests();
    $diagramRequests->requests();

    // A part with a time does not change the number of requests.
    $cache->set('page', TRUE, tags: [DiagramRequests::CACHE_TAG]);
    $diagramRequests->record(['count:disk' => 0.125]);
    self::assertNotFalse($cache->get('page'));

    // Every part is fast, so the parts fit in one request.
    $diagramRequests->record(\array_fill_keys([...$this->counts, ...$this->checks], 1 / 64));
    self::assertFalse($cache->get('page'));

    // The times change, but the parts still fit in one request.
    $cache->set('page', TRUE, tags: [DiagramRequests::CACHE_TAG]);
    $diagramRequests->record(['count:disk' => 1 / 32, 'orphaned-files' => 0.125]);
    self::assertNotFalse($cache->get('page'));

    // The request of every part now takes longer than 0.75 seconds.
    $diagramRequests->record(['count:disk' => 4.0]);
    self::assertFalse($cache->get('page'));
  }

  /**
   * Tests the `parts` query parameter of the diagram data.
   *
   * The data has only the parts of the request. An unknown part is skipped. The time of each part is measured. The
   * data has only the counts of the count parts in the request.
   */
  public function testParts(): void {
    $diagram = $this->diagram('count:file-entity,unused-files,unknown');
    self::assertSame(['reports', 'counts'], \array_keys($diagram));
    self::assertSame(['unused-files'], \array_keys($diagram['reports']));
    self::assertSame(['file-entity' => NULL], $diagram['counts'] ?? NULL);
    // The graph was never built, so the count is NULL, and the check is empty.
    self::assertSame(['state' => 'empty', 'findings' => 0, 'record' => 'file-entity'], $diagram['reports']['unused-files']);

    // The parts of the request have a time, so the parts are fast and in one request.
    $requests = $this->diagramRequests()->requests();
    self::assertSame(['count:file-entity', 'unused-files'], \array_last($requests));

    $diagram = $this->diagram('orphaned-files');
    self::assertSame(['reports'], \array_keys($diagram));
    self::assertSame(['orphaned-files'], \array_keys($diagram['reports']));

    // Without the parameter, the data has every part.
    $diagram = $this->diagram(NULL);
    self::assertSame($this->checks, \array_keys($diagram['reports']));
    self::assertSame(Reports\FileReports::RECORDS, \array_keys($diagram['counts'] ?? []));
  }

  private function diagramRequests(): DiagramRequests {
    $diagramRequests = $this->container->get(DiagramRequests::class);
    \assert($diagramRequests instanceof DiagramRequests);

    return $diagramRequests;
  }

  /**
   * Gets the diagram data.
   *
   * @param string|null $parts
   *   The `parts` query parameter. NULL for a request without the parameter.
   *
   * @phpstan-return array{reports: array<string, array{state: string, findings: int, record: string}>, counts?: array<string, int|null>}
   */
  private function diagram(?string $parts): array {
    $controller = $this->container->get('class_resolver')->getInstanceFromDefinition(FileAuditDiagramController::class);
    \assert($controller instanceof FileAuditDiagramController);
    $request = new Request($parts === NULL ? [] : ['parts' => $parts]);
    /** @phpstan-var array{reports: array<string, array{state: string, findings: int, record: string}>, counts?: array<string, int|null>} $diagram */
    $diagram = \json_decode((string) $controller($request)->getContent(), TRUE, flags: \JSON_THROW_ON_ERROR);

    return $diagram;
  }

}
