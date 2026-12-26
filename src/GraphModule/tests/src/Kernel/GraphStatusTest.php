<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Drupal\Core\Url;
use Drupal\graph\Controller\GraphStatusController;
use Drupal\graph\Entity\Graph;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\unlink;

/**
 * Tests the Status page.
 *
 * The page has a row per graph, with the graph connection and adapter, and whether the store of the graph responds. The
 * table refreshes itself every five seconds.
 */
#[CoversClass(GraphStatusController::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphStatusTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  /**
   * The graph of the ready connection.
   *
   * The graph is a real file, as SQLite cannot open the virtual site directory of the test.
   */
  private string $ready;

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);

    $this->ready = \sys_get_temp_dir() . '/graph-status-' . \bin2hex(\random_bytes(6)) . '.sqlite';
    (new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->ready])))->ensureSchema();
    $this->setSetting('graph', [
      'connections' => [
        'ready' => 'sqlite:///' . $this->ready,
        'gone' => 'mysql://app:secret@nowhere.invalid:3306/app',
      ],
      'default' => 'ready',
    ]);
    $this->container->get('kernel')->rebuildContainer();

    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'ready'])->save();
    // A namespace of the ready connection without a schema.
    Graph::create(['id' => 'preview', 'label' => 'Preview', 'connection' => 'ready', 'namespace' => 'preview'])->save();
    Graph::create(['id' => 'archive', 'label' => 'Archive', 'connection' => 'gone'])->save();
    Graph::create(['id' => 'old', 'label' => 'Old', 'connection' => 'removed'])->save();
  }

  protected function tearDown(): void {
    if (\is_file($this->ready)) {
      unlink($this->ready);
    }
    parent::tearDown();
  }

  /**
   * Tests that each graph is listed by label, with the connection, the adapter, and whether the store responds.
   *
   * No DSN, and no part of a DSN, is shown.
   */
  public function testList(): void {
    $html = $this->html(\Drupal::classResolver(GraphStatusController::class)->page());

    \preg_match_all('~<tr id="graph-status-([a-z]+)"~', $html, $rows);
    self::assertSame(['archive', 'old', 'preview', 'site'], $rows[1]);

    self::assertMatchesRegularExpression('~id="graph-status-site-indicator" class="graph-status-indicator graph-status-indicator--ok">.*?OK, [\d.]+ ms~s', $html);
    // The namespace has no schema yet.
    self::assertMatchesRegularExpression('~id="graph-status-preview-indicator" class="graph-status-indicator graph-status-indicator--failed">.*?Failed after [\d.]+ ms~s', $html);
    self::assertStringContainsString('ready, namespace preview', $html);
    self::assertMatchesRegularExpression('~id="graph-status-archive-indicator" class="graph-status-indicator graph-status-indicator--failed">.*?Failed after [\d.]+ ms~s', $html);
    self::assertMatchesRegularExpression('~id="graph-status-old-indicator" class="graph-status-indicator graph-status-indicator--failed">.*?Not set up~s', $html);
    self::assertStringContainsString('The connection removed is not in settings.php.', $html);
    self::assertStringNotContainsString('://', \strip_tags($html));
    self::assertStringNotContainsString('secret', $html);
    // No operations, as the graph pages are one tab away.
    self::assertStringNotContainsString('Operations', $html);
    self::assertStringNotContainsString('/graphs/', $html);
  }

  /**
   * Tests that the table refreshes itself every five seconds, replaced by the response.
   *
   * The response is the same table, by the id the table selects, with the same request, so the table keeps refreshing.
   * There is no Refresh button.
   */
  public function testRefresh(): void {
    $html = $this->html(\Drupal::classResolver(GraphStatusController::class)->page());
    $refresh = $this->html(\Drupal::classResolver(GraphStatusController::class)->refresh());

    foreach ([$html, $refresh] as $answer) {
      \preg_match('~<div [^>]*id="' . GraphStatusController::STATUS . '"[^>]*>~', $answer, $table);
      self::assertNotEmpty($table);
      self::assertStringContainsString('hx-get="' . Url::fromRoute('graph.status.refresh')->toString() . '"', $table[0]);
      self::assertStringContainsString('hx-trigger="every 5s"', $table[0]);
      self::assertStringContainsString('hx-swap="outerHTML ignoreTitle:true"', $table[0]);
      // A Content Security Policy without 'unsafe-inline' allows the table.
      self::assertStringNotContainsString('style=', $table[0]);
      self::assertStringContainsString('hx-select="#' . GraphStatusController::STATUS . '"', $table[0]);
      self::assertStringContainsString('hx-target="this"', $table[0]);
    }
    self::assertStringContainsString('id="graph-status-site-indicator"', $refresh);
    self::assertStringNotContainsString('<button', $html);
  }

  /**
   * Tests that the Status page is the first graph page, and that the settings have a separate page.
   */
  public function testFirstPage(): void {
    self::assertSame('/admin/config/graph/status', Url::fromRoute('graph.status')->toString());
    self::assertSame('/admin/config/graph/settings', Url::fromRoute('graph.settings')->toString());
  }

  /**
   * Tests that the graph pages are in a section of the Configuration page, not in a core section.
   */
  public function testConfigurationSection(): void {
    self::assertSame('/admin/config/graph', Url::fromRoute('graph.admin_config')->toString());

    /** @var array<string, array{parent: string, weight: int, route_name: string}> $links */
    $links = $this->container->get('plugin.manager.menu.link')->getDefinitions();
    self::assertSame('system.admin_config', $links['graph.admin_config']['parent']);

    $section = \array_filter($links, static fn (array $link): bool => $link['parent'] === 'graph.admin_config');
    \uasort($section, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);
    self::assertSame([
      'graph.status',
      'entity.graph.collection',
      'graph.settings',
      'entity.graph_preset.collection',
      'graph.connections',
      'graph.listeners',
      'graph.entities',
      'graph.menus',
      'graph.file_systems',
    ], \array_keys($section));

    // The route of each link exists.
    foreach ($section as $link) {
      self::assertStringStartsWith('/admin/config/graph/', Url::fromRoute($link['route_name'])->toString());
    }
  }

  /**
   * @phpstan-param array<string, mixed> $build
   */
  private function html(array $build): string {
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
