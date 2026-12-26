<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Form\GraphMenusForm;
use Drupal\graph\Hook\GraphMenuHooks;
use Drupal\graph\Settings\GraphMenus;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\KernelTests\KernelTestBase;
use Drupal\system\Entity\Menu;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the menus that the menu source reads for each graph, and the Menus page.
 */
#[CoversClass(GraphMenus::class)]
#[CoversClass(GraphSourceSettings::class)]
#[CoversClass(GraphMenusForm::class)]
#[CoversClass(GraphMenuHooks::class)]
#[CoversClass(Bridge\Source\MenuSettings::class)]
#[CoversClass(Bridge\Source\SourceSettingsSerializer::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphMenusTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['graph']);
    foreach (['main' => 'Main navigation', 'footer' => 'Footer', 'account' => 'User account menu'] as $id => $label) {
      Menu::create(['id' => $id, 'label' => $label])->save();
    }
  }

  /**
   * Tests that the Menus page is available only when a graph has the menu source.
   */
  public function testAccess(): void {
    $this->setUpCurrentUser([], ['administer graph']);
    Graph::create(['id' => 'files', 'label' => 'Files', 'connection' => 'drupal', 'sources' => ['filesystem']])->save();
    self::assertFalse(Url::fromRoute('graph.menus')->access());

    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'site', 'sources' => ['drupal-menus']])->save();
    $this->container->get('entity_type.manager')->getAccessControlHandler('graph')->resetCache();
    self::assertTrue(Url::fromRoute('graph.menus')->access());

    $this->setUpCurrentUser();
    self::assertFalse(Url::fromRoute('graph.menus')->access(), 'The page needs the permission');
  }

  /**
   * Tests that a graph reads no menus until menus are set, then the default menus, then the menus of the graph.
   *
   * The `site` graph is customised, and the `other` graph is not. The `files` graph does not have the menu source, so
   * the Menus page does not list the graph.
   */
  public function testMenus(): void {
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'site', 'sources' => ['drupal-menus']])->save();
    Graph::create(['id' => 'other', 'label' => 'Other', 'connection' => 'drupal', 'namespace' => 'other', 'sources' => ['drupal-menus']])->save();
    Graph::create(['id' => 'files', 'label' => 'Files', 'connection' => 'drupal', 'namespace' => 'files', 'sources' => ['filesystem']])->save();
    $this->container->get('kernel')->rebuildContainer();
    self::assertSame([], $this->menusOf('site'), 'No menus are read until menus are set');
    self::assertSame(['site', 'other'], \array_keys($this->container->get(GraphMenus::class)->graphs()) |> (static fn (array $ids): array => \array_reverse($ids)));

    // The default menus.
    $this->submit(['main', 'footer']);
    self::assertSame(['main', 'footer'], $this->config('graph.settings')->get('source-settings.drupal-menus.menus'));
    self::assertNull($this->container->get(GraphSourceSettings::class)->of($this->graph('site'), Bridge\Source\MenuGraphSource::class));
    self::assertSame(['main', 'footer'], $this->menusOf('site'));
    self::assertSame(['main', 'footer'], $this->menusOf('other'));

    // The menus of a graph replace the default menus.
    $this->submit(['main', 'footer'], ['site' => ['account']]);
    self::assertSame(['account'], $this->container->get(GraphSourceSettings::class)->of($this->graph('site'), Bridge\Source\MenuGraphSource::class)?->menus);
    self::assertSame(['drupal-menus' => ['menus' => ['account']]], $this->config('graph.graph.site')->get('source-settings'));
    $this->assertConfigSchemaByName('graph.graph.site');
    self::assertSame(['account'], $this->menusOf('site'));
    self::assertSame(['main', 'footer'], $this->menusOf('other'));
    $this->assertConfigSchemaByName('graph.settings');

    // A customised graph can read no menus.
    $this->submit(['main', 'footer'], ['site' => []]);
    self::assertSame([], $this->container->get(GraphSourceSettings::class)->of($this->graph('site'), Bridge\Source\MenuGraphSource::class)?->menus);
    self::assertSame([], $this->menusOf('site'));

    // A graph that is no longer customised reads the default menus.
    $this->submit(['main']);
    self::assertNull($this->container->get(GraphSourceSettings::class)->of($this->graph('site'), Bridge\Source\MenuGraphSource::class));
    self::assertSame(['main'], $this->menusOf('site'));
  }

  /**
   * Tests that a deleted menu is removed from the default menus and from the menus of each customised graph.
   *
   * The `site` graph has two menus, and the `other` graph has only the deleted menu. The `plain` graph is not
   * customised.
   */
  public function testMenuDelete(): void {
    $settings = $this->container->get(GraphSourceSettings::class);
    $settings->setDefault(Bridge\Source\MenuGraphSource::class, new Bridge\Source\MenuSettings(menus: ['main', 'footer']));
    foreach (['site' => ['footer', 'account'], 'other' => ['footer']] as $id => $menus) {
      $graph = Graph::create(['id' => $id, 'label' => $id, 'connection' => 'drupal', 'namespace' => $id, 'sources' => ['drupal-menus']]);
      $settings->set($graph, Bridge\Source\MenuGraphSource::class, new Bridge\Source\MenuSettings(menus: $menus))->save();
    }
    Graph::create(['id' => 'plain', 'label' => 'Plain', 'connection' => 'drupal', 'namespace' => 'plain', 'sources' => ['drupal-menus']])->save();

    Menu::load('footer')?->delete();

    self::assertSame(['main'], $settings->default(Bridge\Source\MenuGraphSource::class)->menus);
    self::assertSame(['account'], $settings->of($this->graph('site'), Bridge\Source\MenuGraphSource::class)?->menus);
    self::assertSame([], $settings->of($this->graph('other'), Bridge\Source\MenuGraphSource::class)?->menus, 'The graph stays customised, with no menus');
    self::assertNull($settings->of($this->graph('plain'), Bridge\Source\MenuGraphSource::class));
    $this->assertConfigSchemaByName('graph.settings');
    $this->assertConfigSchemaByName('graph.graph.site');

    // A menu that no settings have changes nothing.
    Menu::load('account')?->delete();
    self::assertSame(['main'], $settings->default(Bridge\Source\MenuGraphSource::class)->menus);
    self::assertSame([], $settings->of($this->graph('site'), Bridge\Source\MenuGraphSource::class)?->menus);
  }

  /**
   * Tests that each menu on the Menus page has a Graph link, only for a user who can open the Graph page of the menu.
   */
  public function testGraphLinks(): void {
    $this->enableModules(['menu_ui']);
    // The Graph page of a menu needs the default connection.
    $this->config('graph.settings')->set('default-connection', 'drupal')->save();
    $this->container->get('kernel')->rebuildContainer();
    $this->container->get('router.builder')->rebuild();
    Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'site', 'sources' => ['drupal-menus']])->save();
    $this->container->get(GraphSourceSettings::class)->set($this->graph('site'), Bridge\Source\MenuGraphSource::class, new Bridge\Source\MenuSettings(menus: ['main']))->save();

    $this->setUpCurrentUser([], ['administer graph', 'administer menu', GraphTabAccess::TAB_PERMISSION]);
    $form = $this->container->get('form_builder')->getForm(GraphMenusForm::class);
    $renderer = $this->container->get('renderer');
    foreach (['account', 'footer', 'main'] as $menuId) {
      self::assertStringContainsString("/admin/structure/menu/manage/{$menuId}/graph\"", (string) $renderer->renderInIsolation($form['menus'][$menuId]['menu']));
    }
    // The table has a column for the default menus and a column for the graph.
    self::assertSame(['default', 'site', 'menu'], \array_keys($form['menus']['#header']));
    self::assertFalse($form['menus']['main']['default']['#default_value']);
    self::assertTrue($form['menus']['main']['site']['#default_value']);
    self::assertTrue($form['menus']['customise_row']['site']['#default_value']);

    $this->setUpCurrentUser([], ['administer graph']);
    $form = $this->container->get('form_builder')->getForm(GraphMenusForm::class);
    self::assertStringNotContainsString('/graph"', (string) $this->container->get('renderer')->renderInIsolation($form['menus']['main']['menu']), 'No link for a user who cannot open the Graph page');
  }

  /**
   * Submits the Menus page, and rebuilds the container the same as the next request does.
   *
   * A form that is submitted from code keeps the default of a checkbox that has no value, so every checkbox gets a
   * value. NULL unchecks a checkbox.
   *
   * @param list<string> $default
   *   The default menus to check.
   * @param array<string, list<string>> $customised
   *   The menus to check for each graph to customise, keyed by graph id. The other graphs are not customised.
   */
  private function submit(array $default, array $customised = []): void {
    $checked = static fn (array $menus): array => \array_map(static fn (string $id): ?int => \in_array($id, $menus, TRUE) ? 1 : NULL, ['main' => 'main', 'footer' => 'footer', 'account' => 'account']);
    $values = ['menus' => $checked($default), 'graphs' => []];
    foreach (\array_keys($this->container->get(GraphMenus::class)->graphs()) as $graphId) {
      $values['graphs'][$graphId] = [
        'override' => isset($customised[$graphId]) ? 1 : NULL,
        'menus' => $checked($customised[$graphId] ?? []),
      ];
    }
    $form_state = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm(GraphMenusForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    $this->container->get('kernel')->rebuildContainer();
  }

  /**
   * Gets the ids of the menus that the menu source reads while a graph is loaded.
   *
   * @return list<string>
   *   The menu ids.
   */
  private function menusOf(string $graphId): array {
    $graph = $this->graph($graphId);
    $source = $this->container->get(Bridge\Source\MenuGraphSource::class);
    $namespaces = $this->container->get(Bridge\Source\EntityGraphDispatcherLocator::class);
    self::assertInstanceOf(Bridge\Source\EntityGraphDispatcherLocator::class, $namespaces);

    return $namespaces->in($graph->connection(), $graph->namespace(), static fn (): array => $source->menuSettings()->menus);
  }

  private function graph(string $id): Graph {
    $graph = Graph::load($id);
    self::assertInstanceOf(Graph::class, $graph);

    return $graph;
  }

}
