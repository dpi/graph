<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel\Ui;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\YamlFileLoader;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reachability\EventSubscriber\ReportsSubscriber;
use Drupal\reachability\Form\ReachabilitySettingsForm;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Routing\ReportRoutes;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Ui\Hook\ReportLinks;
use Drupal\reachability\Ui\ReachabilityUiPass;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes;

/**
 * Tests the choice of whether the UI is enabled (reachability.settings ui).
 *
 * The UI is enabled as installed. Disabling or enabling the UI, on the settings page or in config, rebuilds the
 * container, the routes, the menu links and the tabs immediately.
 */
#[Attributes\CoversClass(ReachabilitySettingsForm::class)]
#[Attributes\CoversClass(ReachabilitySettings::class)]
#[Attributes\CoversClass(ReachabilityUiPass::class)]
#[Attributes\CoversClass(ReportsSubscriber::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReachabilityUiConfigTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node', 'pinto', 'graph', 'sm', 'reachability'];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'node', 'graph', 'reachability']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that the UI is enabled as installed, valid by the schema, and that the page offers the choice.
   */
  public function testInstalled(): void {
    self::assertTrue($this->config('reachability.settings')->get('ui'));
    $this->assertConfigSchemaByName('reachability.settings');
    self::assertTrue($this->container->get(ReachabilitySettings::class)->uiEnabled());
    self::assertTrue($this->container->getParameter(ReachabilityUiPass::PARAMETER));
    self::assertFalse($this->container->getParameter(ReachabilityUiPass::SET_BY_PARAMETER));
    self::assertTrue($this->uiPresent());

    $form = $this->container->get('form_builder')->getForm(ReachabilitySettingsForm::class);
    self::assertSame('checkbox', $form['ui']['#type']);
    self::assertTrue($form['ui']['#default_value']);
    self::assertFalse($form['ui']['#disabled']);
  }

  /**
   * Tests that the module services.yml defines the parameter.
   *
   * The parameter is TRUE, so the choice on the settings page decides, and the site services.yml can set the parameter
   * to FALSE.
   */
  public function testParameter(): void {
    $container = new ContainerBuilder();
    (new YamlFileLoader($container))->load(\dirname(__DIR__, 4) . '/reachability.services.yml');
    self::assertTrue($container->hasParameter(ReachabilityUiPass::PARAMETER));
    self::assertTrue($container->getParameter(ReachabilityUiPass::PARAMETER));
  }

  /**
   * Tests that saving the page with the UI disabled removes the UI from the container, the routes and the menu.
   *
   * Enabling the UI again brings each back.
   */
  public function testForm(): void {
    $form_state = $this->submitSettingsForm(['ui' => NULL]);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('reachability.settings')->get('ui'));
    $this->assertConfigSchemaByName('reachability.settings');
    self::assertFalse($this->container->get(ReachabilitySettings::class)->uiEnabled());
    self::assertFalse($this->container->getParameter(ReachabilityUiPass::PARAMETER));
    self::assertFalse($this->uiPresent());

    $this->submitSettingsForm(['ui' => 1]);
    self::assertTrue($this->config('reachability.settings')->get('ui'));
    self::assertTrue($this->uiPresent());
  }

  /**
   * Tests disabling the UI however the setting is saved, such as by `dr cset` or a config import, not only the form.
   */
  public function testConfig(): void {
    $this->config('reachability.settings')->set('ui', FALSE)->save();
    self::assertFalse($this->uiPresent());
    // The settings page still exists.
    self::assertNotSame([], $this->container->get('router.route_provider')->getRoutesByNames(['reachability.settings']));
    self::assertTrue($this->container->get('plugin.manager.menu.link')->hasDefinition('reachability.settings'));

    // Config without the setting, such as the config of a site installed before the setting, enables the UI.
    $this->config('reachability.settings')->clear('ui')->save();
    self::assertTrue($this->uiPresent());
  }

  /**
   * Checks whether the UI is in the container, and the report routes, menu links and tabs exist.
   *
   * The UI has all of these or none. The permission of each report is defined either way, so a role keeps the
   * permission while the UI is disabled.
   *
   * @phpstan-impure
   */
  private function uiPresent(): bool {
    $registered = \in_array(ReportLinks::class, $this->container->getServiceIds(), TRUE);
    $routes = $this->container->get('router.route_provider');
    $links = $this->container->get('plugin.manager.menu.link');
    $tasks = $this->container->get('plugin.manager.menu.local_task');
    $permissions = $this->container->get('user.permissions')->getPermissions();
    self::assertSame($registered, $routes->getRoutesByNames([ReportRoutes::OVERVIEW]) !== [], 'overview: routed');
    self::assertSame($registered, $links->hasDefinition(ReportRoutes::OVERVIEW), 'overview: linked');
    self::assertSame($registered, $routes->getRoutesByNames(['entity.node.reachability']) !== [], 'entity tab: routed');
    foreach (ReachabilityReport::cases() as $report) {
      self::assertSame($registered, $this->container->has($report->controller()), $report->value . ': registered');
      self::assertSame($registered, $routes->getRoutesByNames([$report->route()]) !== [], $report->value . ': routed');
      self::assertSame($registered, $links->hasDefinition($report->route()), $report->value . ': linked');
      self::assertSame($registered, $tasks->hasDefinition($report->route()), $report->value . ': tabbed');
      self::assertArrayHasKey($report->permission(), $permissions);
    }

    return $registered;
  }

  /**
   * Submits the settings page.
   *
   * @param array<string, mixed> $values
   *   The submitted values. A fetch setting is submitted with the default.
   */
  private function submitSettingsForm(array $values): FormStateInterface {
    $values += ['graph' => '', 'sync-interval' => '86400', 'fetch-interval' => '86400', 'host-interval' => '12', 'fetch-concurrency' => '20', 'fetch-keep' => '10', 'fetch-max-age' => '7776000'];
    $form_state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm(ReachabilitySettingsForm::class, $form_state);

    return $form_state;
  }

}
