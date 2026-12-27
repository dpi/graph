<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Menu\MenuLinkInterface;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reachability\Form\ReachabilitySettingsForm;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;

/**
 * Tests the settings page: the route, the permission, the menu link and the form.
 */
#[Attributes\CoversClass(ReachabilitySettingsForm::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class SettingsFormTest extends KernelTestBase {

  use UserCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'pinto',
    'graph',
    'sm',
    'reachability',
  ];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'graph', 'reachability']);
    $this->container->get('router.builder')->rebuild();
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal'])->save();
    // User 1 has every permission, so the users below are created after.
    $this->createUser();
  }

  /**
   * Tests that only a user with the permission reaches the page, which the menu and the module page link to.
   */
  public function testPage(): void {
    $url = Url::fromRoute('reachability.settings');
    self::assertSame('/admin/config/graph/reachability', $url->toString());
    self::assertFalse($url->access($this->createUser(['administer graph'])));
    self::assertTrue($url->access($this->createUser(['administer reachability'])));

    $link = $this->container->get('plugin.manager.menu.link')->createInstance('reachability.settings');
    self::assertInstanceOf(MenuLinkInterface::class, $link);
    self::assertSame('graph.admin_config', $link->getParent());
    self::assertSame('reachability.settings', $link->getRouteName());

    $info = $this->container->get('extension.list.module')->getExtensionInfo('reachability');
    self::assertSame('reachability.settings', $info['configure'] ?? NULL);
    $permission = $this->container->get('user.permissions')->getPermissions()['administer reachability'] ?? NULL;
    self::assertIsArray($permission);
    self::assertTrue($permission['restrict access'] ?? FALSE);
  }

  /**
   * Tests that the form shows the settings, and saves the settings.
   *
   * The default graph is an empty choice, saved as NULL. An interval set otherwise is offered with the intervals.
   */
  public function testForm(): void {
    $form = $this->container->get('form_builder')->getForm(ReachabilitySettingsForm::class);
    self::assertSame(['', 'site'], \array_map(\strval(...), \array_keys($form['graph']['#options'])));
    self::assertSame('', $form['graph']['#default_value']);
    self::assertSame(86400, $form['sync-interval']['#default_value']);
    self::assertTrue($form['sync-after-seed']['#default_value']);
    self::assertTrue($form['sync-after-changes']['#default_value']);
    self::assertSame([0, 3600, 21600, 43200, 86400, 604800], \array_keys($form['sync-interval']['#options']));
    self::assertSame(86400, $form['fetches']['fetch-interval']['#default_value']);
    self::assertSame([0, 3600, 21600, 43200, 86400, 604800], \array_keys($form['fetches']['fetch-interval']['#options']));
    self::assertSame(12, $form['fetches']['host-interval']['#default_value']);
    self::assertSame(20, $form['fetches']['fetch-concurrency']['#default_value']);
    self::assertSame(10, $form['fetches']['fetch-keep']['#default_value']);
    self::assertSame(7776000, $form['fetches']['fetch-max-age']['#default_value']);
    self::assertSame('Forever', (string) $form['fetches']['fetch-max-age']['#options'][0]);
    self::assertSame('3 months', (string) $form['fetches']['fetch-max-age']['#options'][7776000]);
    self::assertFalse($form['run-command']['#default_value']);
    self::assertSame('icon', $form['tab-status']['#default_value']);
    self::assertSame(['icon', 'text', 'off'], \array_keys($form['tab-status']['#options']));

    $this->submit(['graph' => 'site', 'sync-interval' => '3600', 'fetch-interval' => '21600', 'host-interval' => '30', 'fetch-concurrency' => '5', 'fetch-keep' => '5', 'fetch-max-age' => '0', 'run-command' => '1', 'tab-status' => 'off', 'sync-after-seed' => NULL, 'sync-after-changes' => NULL]);
    $config = $this->config('reachability.settings');
    self::assertSame('site', $config->get('graph'));
    self::assertSame(3600, $config->get('sync-interval'));
    self::assertFalse($config->get('sync-after-seed'));
    self::assertFalse($config->get('sync-after-changes'));
    self::assertSame(21600, $config->get('fetch-interval'));
    self::assertSame(30, $config->get('host-interval'));
    self::assertSame(5, $config->get('fetch-concurrency'));
    self::assertSame(5, $config->get('fetch-keep'));
    self::assertSame(0, $config->get('fetch-max-age'));
    self::assertTrue($config->get('run-command'));
    self::assertSame('off', $config->get('tab-status'));

    $this->submit(['graph' => '', 'sync-interval' => '0']);
    self::assertNull($this->config('reachability.settings')->get('graph'));
    self::assertSame(0, $this->config('reachability.settings')->get('sync-interval'));

    $this->config('reachability.settings')->set('sync-interval', 7200)->save();
    $form = $this->container->get('form_builder')->getForm(ReachabilitySettingsForm::class);
    self::assertSame(7200, $form['sync-interval']['#default_value']);
    self::assertSame('Every 2 hours', (string) $form['sync-interval']['#options'][7200]);
  }

  /**
   * Tests that a graph or an interval not offered is refused.
   */
  public function testInvalid(): void {
    $errors = $this->submit(['graph' => 'missing', 'sync-interval' => '-5', 'host-interval' => '0', 'fetch-concurrency' => '0', 'fetch-keep' => '-1'], FALSE);
    self::assertArrayHasKey('graph', $errors);
    self::assertArrayHasKey('sync-interval', $errors);
    self::assertArrayHasKey('host-interval', $errors);
    self::assertArrayHasKey('fetch-concurrency', $errors);
    self::assertArrayHasKey('fetch-keep', $errors);
    // The form copies the values to the editable config while validating, so the stored config is read.
    $stored = $this->container->get('config.storage')->read('reachability.settings');
    self::assertIsArray($stored);
    self::assertNull($stored['graph']);
    self::assertSame(86400, $stored['sync-interval']);
  }

  /**
   * Submits the form.
   *
   * @param array<string, string|null> $values
   *   The submitted values. A fetch setting not given is submitted with the default.
   * @param bool $valid
   *   Whether the values must be valid.
   *
   * @return array<string, mixed>
   *   The form errors.
   */
  private function submit(array $values, bool $valid = TRUE): array {
    $values += ['fetch-interval' => '86400', 'host-interval' => '12', 'fetch-concurrency' => '20', 'fetch-keep' => '10', 'fetch-max-age' => '7776000'];
    $form_state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm(ReachabilitySettingsForm::class, $form_state);
    $errors = \array_map(\strval(...), $form_state->getErrors());
    if ($valid) {
      self::assertSame([], $errors);
    }

    return $errors;
  }

}
