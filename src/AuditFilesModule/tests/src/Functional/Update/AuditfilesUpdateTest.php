<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Functional\Update;

use Drupal\Component\Serialization\Yaml;
use Drupal\FunctionalTests\Update\UpdatePathTestBase;
use Drupal\graph\Entity\Graph;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\user\Entity\Role;
use PHPUnit\Framework\Attributes;
use function Safe\file_get_contents;

/**
 * Tests the update from Audit Files 4.x.
 *
 * The site has auditfiles 4.x installed, and the graph and Pinto modules installed before the update. The update
 * replaces the 4.x settings with the default settings, adds the File audit graph, and maps the 4.x permissions.
 */
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class AuditfilesUpdateTest extends UpdatePathTestBase {

  use SchemaCheckTestTrait;

  protected function setDatabaseDumpFiles(): void {
    $this->databaseDumpFiles = [
      DRUPAL_ROOT . '/core/modules/system/tests/fixtures/update/drupal-11.3.0.bare.standard.php.gz',
      __DIR__ . '/../../../fixtures/update/auditfiles-4.php',
    ];
  }

  /**
   * Installs the graph and Pinto modules, then adds auditfiles 4.x to core.extension.
   *
   * The site is then as `drush en graph pinto` leaves the site after Composer updates auditfiles to 5.x. The container
   * of auditfiles 5.x cannot be built without the graph and Pinto modules, so auditfiles is added last.
   */
  public function installDrupal(): void {
    parent::installDrupal();
    $this->container->get('module_installer')->install(['graph', 'pinto']);
    $extension = \Drupal::configFactory()->getEditable('core.extension');
    $modules = $extension->get('module');
    \assert(\is_array($modules));
    $modules['auditfiles'] = 0;
    $extension->set('module', \module_config_sort($modules))->save();
  }

  /**
   * Tests the update from Audit Files 4.x.
   */
  public function testUpdate(): void {
    $this->runUpdates();

    $module_handler = $this->container->get('module_handler');
    self::assertTrue($module_handler->moduleExists('graph'));
    self::assertTrue($module_handler->moduleExists('pinto'));
    self::assertSame(11501, $this->container->get('update.update_hook_registry')->getInstalledVersion('auditfiles'));

    // The settings are the default settings, without a 4.x key.
    $default = Yaml::decode(file_get_contents(\dirname(__DIR__, 4) . '/config/install/auditfiles.settings.yml'));
    $settings = $this->config('auditfiles.settings')->getRawData();
    unset($settings['_core']);
    self::assertSame($default, $settings);
    $this->assertConfigSchemaByName('auditfiles.settings');
    self::assertSame(['auditfiles.settings'], $this->container->get('config.factory')->listAll('auditfiles.'));

    self::assertNotNull(Graph::load('auditfiles'));
    $this->assertConfigSchemaByName('graph.graph.auditfiles');

    $auditor = Role::load('auditor');
    self::assertNotNull($auditor);
    self::assertTrue($auditor->hasPermission('administer auditfiles'));
    self::assertTrue($auditor->hasPermission('access file audit reports'));
    self::assertFalse($auditor->hasPermission('configure audit files reports'));
    self::assertFalse($auditor->hasPermission('access audit files reports'));
    $authenticated = Role::load('authenticated');
    self::assertNotNull($authenticated);
    self::assertTrue($authenticated->hasPermission('access file audit reports'));
    self::assertFalse($authenticated->hasPermission('access audit files reports'));
    self::assertFalse($authenticated->hasPermission('administer auditfiles'));

    // The pages of the module work after the update.
    $this->drupalLogin($this->rootUser);
    $this->drupalGet('/admin/reports/file-audit');
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet('/admin/config/media/file-audit');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldValueEquals('graph', 'auditfiles');
  }

}
