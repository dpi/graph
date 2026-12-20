<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\TimingText;
use Drupal\graph\Ui\Tab\UsageTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\preg_replace;

/**
 * Tests the time a section of the Graph tab took.
 *
 * By default, the section shows the total. With profiling, the section shows the timings of each lookup or the figures
 * reported by the store, and the connection searched.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(TimingText::class)]
#[CoversClass(EntityGraphController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabTimingsTest extends GraphTabTestBase {

  /**
   * Each row shows the timings of the lookups.
   */
  public function testRowTimings(): void {
    $this->config('graph.settings')->set('profiling', 'timings')->save();

    $page = $this->html($this->page($this->page));
    // The search, then one lookup per reference on the path of each row: content type (1), media (3), file (4).
    self::assertMatchesRegularExpression('/reachable\(drupal:entity:node:\d+, Out, 10 hops\)/', $page);
    $rows = $this->table($this->page, 'uses');
    self::assertCount(1, $this->cell($rows[0], 3));
    self::assertCount(3, $this->cell($rows[1], 3));
    self::assertCount(4, $this->cell($rows[2], 3));
    // The file row reuses the first three lookups of the media row.
    self::assertStringContainsString(' ms, shared', $this->html($this->cell($rows[2], 3)));
    self::assertStringNotContainsString('loaded', $page);
    // The time of the search is in the note under the table.
    self::assertMatchesRegularExpression('/Took [\d.]+ ms \(search [\d.]+ ms\)/', preg_replace('/\s+/', ' ', \strip_tags($page)));
  }

  /**
   * The figures reported by the store are opt in.
   */
  public function testStoreFigures(): void {
    $this->config('graph.settings')->set('profiling', 'store')->save();

    // The media row: one line per lookup.
    $lines = \array_filter(\array_map('trim', \explode("\n", \strip_tags($this->html($this->cell($this->table($this->page, 'uses')[1], 3))))));
    self::assertCount(3, $lines);
    foreach ($lines as $line) {
      self::assertMatchesRegularExpression('/^[\d.]+ ms(, shared)?, loaded \d+ nodes? and \d+ edges? in [\d.]+ ms, no cache$/', $line);
    }
    self::assertMatchesRegularExpression('/\(search [\d.]+ ms, loaded \d+ nodes? and \d+ edges? in [\d.]+ ms, no cache\)/', $this->html($this->page($this->page)));
  }

  /**
   * Without profiling, there are no timings.
   */
  public function testNoProfiling(): void {
    $this->config('graph.settings')->set('profiling', 'off')->save();

    $page = $this->html($this->page($this->page));
    self::assertStringNotContainsString('Timing', $page);
    self::assertStringNotContainsString(' ms', $page);
    // Path, then operations.
    self::assertCount(4, $this->table($this->page, 'uses')[0]);
  }

  /**
   * A store without a connection name is not named.
   */
  public function testNoConnectionName(): void {
    self::assertStringNotContainsString(' connection', $this->html($this->page($this->page)));
  }

  /**
   * The connection searched is named.
   */
  public function testConnectionName(): void {
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver(new AdapterGraphStore($this->graph->adapter, 'main')));

    self::assertMatchesRegularExpression('/Took [\d.]+ ms on the main connection/', $this->html($this->page($this->page)));
  }

  /**
   * Tests that the total, under the table, is the default, without a Timing column.
   */
  public function testDefault(): void {
    $page = $this->html($this->page($this->page));
    self::assertStringContainsString('Took ', $page);
    self::assertStringNotContainsString('Timing', $page);
    self::assertStringNotContainsString('(search', $page);
    self::assertCount(4, $this->table($this->page, 'uses')[0]);

    $html = $this->html($this->section($this->page, 'uses')());
    self::assertGreaterThan(\strpos($html, '</table>'), \strpos($html, 'Took '));
  }

}
