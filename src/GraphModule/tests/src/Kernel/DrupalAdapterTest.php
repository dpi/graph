<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Database\Database;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the drupal:// connection graph is the graph of the test site.
 *
 * The graph tables are in the database the tests run on, which tests running at the same time share. So the graph is
 * in the namespace of the table prefix of the test.
 */
#[CoversClass(Bridge\Adapter\DrupalAdapterFactory::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class DrupalAdapterTest extends KernelTestBase {

  use GraphStoreTrait;

  protected static $modules = ['system', 'user', 'graph'];

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  /**
   * The graph is in the namespace of the table prefix.
   */
  public function testNamespace(): void {
    $this->store = new AdapterGraphStore($this->adapters()->get('drupal'));
    $this->store->ensureSchema();

    $info = Database::getConnection()->getConnectionOptions();
    $schema = DriverManager::getConnection(Bridge\Adapter\DrupalAdapterFactory::params($info))->createSchemaManager();
    self::assertTrue($schema->tablesExist(['graph_' . $this->databasePrefix . '_nodes']));
  }

}
