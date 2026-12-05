<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\graph\Hook\GraphRequirements;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\unlink;

/**
 * Tests the status report entry for each graph connection.
 *
 * One connection is ready, and one cannot be reached.
 */
#[CoversClass(GraphRequirements::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphRequirementsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'graph'];

  /**
   * The graph of the ready connection.
   *
   * The graph is a real file, as SQLite cannot open the virtual site directory of the test.
   */
  private string $ready;

  protected function setUp(): void {
    parent::setUp();

    $this->ready = \sys_get_temp_dir() . '/graph-requirements-' . \bin2hex(\random_bytes(6)) . '.sqlite';
    (new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->ready])))->ensureSchema();
    $this->setSetting('graph', [
      'connections' => [
        'ready' => 'sqlite:///' . $this->ready,
        'gone' => 'mysql://app:secret@nowhere.invalid:3306/app',
      ],
      'default' => 'ready',
    ]);
    $this->container->get('kernel')->rebuildContainer();
  }

  private static function text(mixed $value): string {
    self::assertTrue(\is_string($value) || $value instanceof \Stringable);

    return (string) $value;
  }

  protected function tearDown(): void {
    if (\is_file($this->ready)) {
      unlink($this->ready);
    }
    parent::tearDown();
  }

  /**
   * Each connection has an entry.
   */
  public function testEntries(): void {
    // The rebuilt container, with the connections above.
    $requirements = \Drupal::classResolver(GraphRequirements::class)->runtime();

    self::assertSame(['graph_connection_ready', 'graph_connection_gone', 'graph_connection_drupal'], \array_keys($requirements));

    $ready = $requirements['graph_connection_ready'];
    self::assertSame('Graph connection <em class="placeholder">ready</em>', self::text($ready['title']));
    self::assertMatchesRegularExpression('/^OK, [\d.]+ ms$/', self::text($ready['value']));
    self::assertSame(RequirementSeverity::OK, $ready['severity']);
    self::assertSame('<code>Dpi\Graph\Adapter\Bridge\Doctrine\SqlAdapter</code>', self::text($ready['description']));

    $gone = $requirements['graph_connection_gone'];
    self::assertMatchesRegularExpression('/^Failed after [\d.]+ ms$/', self::text($gone['value']));
    self::assertSame(RequirementSeverity::Warning, $gone['severity']);
    self::assertStringStartsWith('<code>Dpi\Graph\Adapter\Bridge\Doctrine\SqlAdapter</code>: ', self::text($gone['description']));
    // No DSN, and no part of a DSN.
    foreach ($requirements as $requirement) {
      self::assertStringNotContainsString('://', self::text($requirement['description']));
      self::assertStringNotContainsString('secret', self::text($requirement['description']));
    }
  }

}
