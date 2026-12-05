<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\YamlFileLoader;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\graph\EventSubscriber\GraphConnectionsSubscriber;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Ui\GraphUiPass;
use Drupal\graph\Ui\Hook\GraphTabHooks;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the choice of whether the UI is enabled (graph.settings ui).
 *
 * The UI is enabled as installed. Disabling or enabling the UI, on the Settings page or in config, rebuilds the
 * container and the routes immediately.
 */
#[CoversClass(GraphSettingsForm::class)]
#[CoversClass(GraphUiPass::class)]
#[CoversClass(GraphConnectionsSubscriber::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphUiConfigTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'node', 'graph']);
  }

  /**
   * Tests that the UI is enabled as installed, valid by the schema, and that the page offers the choice.
   */
  public function testInstalled(): void {
    self::assertTrue($this->config('graph.settings')->get('ui'));
    $this->assertConfigSchemaByName('graph.settings');
    self::assertTrue($this->container->getParameter('graph.ui'));
    self::assertFalse($this->container->getParameter('graph.ui_set_by_parameter'));
    self::assertTrue($this->uiPresent());

    $form = $this->container->get('form_builder')->getForm(GraphSettingsForm::class);
    self::assertSame('checkbox', $form['general']['ui']['#type']);
    self::assertTrue($form['general']['ui']['#default_value']);
    self::assertFalse($form['general']['ui']['#disabled']);
  }

  /**
   * Tests that the module services.yml defines the parameter.
   *
   * The parameter is TRUE, so the choice on the Settings page decides, and the site services.yml can set the parameter
   * to FALSE.
   */
  public function testParameter(): void {
    $container = new ContainerBuilder();
    (new YamlFileLoader($container))->load(\dirname(__DIR__, 4) . '/graph.services.yml');
    self::assertTrue($container->hasParameter('graph.ui'));
    self::assertTrue($container->getParameter('graph.ui'));
  }

  /**
   * Tests that saving the page with the UI disabled removes the UI from the container and the routes.
   *
   * Enabling the UI again brings both back.
   */
  public function testForm(): void {
    $form_state = $this->submitSettingsForm(['ui' => NULL]);
    self::assertSame([], $form_state->getErrors());
    self::assertFalse($this->config('graph.settings')->get('ui'));
    self::assertFalse($this->container->getParameter('graph.ui'));
    self::assertFalse($this->uiPresent());

    $this->submitSettingsForm(['ui' => 1]);
    self::assertTrue($this->config('graph.settings')->get('ui'));
    self::assertTrue($this->uiPresent());
  }

  /**
   * Tests disabling the UI however the setting is saved, such as by `drush cset` or a config import, not only the form.
   */
  public function testConfig(): void {
    $this->config('graph.settings')->set('ui', FALSE)->save();
    self::assertFalse($this->uiPresent());
    // The settings pages still exist.
    self::assertNotSame([], $this->container->get('router.route_provider')->getRoutesByNames(['graph.settings']));
  }

  /**
   * Checks whether the UI is in the container and the UI routes exist.
   *
   * @phpstan-impure
   */
  private function uiPresent(): bool {
    $routed = $this->container->get('router.route_provider')->getRoutesByNames(['graph.node']) !== [];
    $registered = \in_array(GraphTabHooks::class, $this->container->getServiceIds(), TRUE);
    self::assertSame($routed, $registered);

    return $routed;
  }

  /**
   * Submits the Settings page.
   *
   * @param array<string, mixed> $values
   *   The submitted values.
   */
  private function submitSettingsForm(array $values): FormStateInterface {
    $form_state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);

    return $form_state;
  }

}
