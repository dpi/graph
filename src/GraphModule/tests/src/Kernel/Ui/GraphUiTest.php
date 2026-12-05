<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Pinto;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\GraphUiPass;
use Drupal\graph\Ui\Hook\GraphTabHooks;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Ui\Redirect\EntityGraphNodeRedirect;
use Drupal\graph\Ui\Routing\GraphRouteEnhancer;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\graph\Ui\Routing\GraphRouteSubscriber;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Pinto\Exception\PintoMissingObjectMapping;
use Pinto\PintoMapping;
use function Safe\preg_grep;

/**
 * Tests that disabling the UI (graph.ui) removes the UI.
 *
 * With the UI disabled, the Graph tabs, the Graph operation, the page of a graph node and the map endpoint are gone.
 * The UI services, hooks and theme hooks are not in the container. The admin pages, which manage config, still exist.
 * GraphTabLinksTest has the UI enabled, the default.
 */
#[CoversClass(GraphUiPass::class)]
#[CoversClass(GraphTabHooks::class)]
#[CoversClass(GraphRoutes::class)]
#[CoversClass(GraphRouteSubscriber::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphUiTest extends KernelTestBase {

  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node', 'pinto', 'graph'];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->setParameter('graph.ui', FALSE);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'node', 'graph']);
  }

  /**
   * Tests that the parameter overrides the choice on the Settings page.
   *
   * The UI is disabled though the config enables the UI. The choice is not available on the page, and saving the page
   * does not change the config.
   */
  public function testParameterOverride(): void {
    self::assertTrue($this->config('graph.settings')->get('ui'));
    self::assertFalse($this->container->getParameter('graph.ui'));
    self::assertTrue($this->container->getParameter('graph.ui_set_by_parameter'));

    $form = $this->container->get('form_builder')->getForm(GraphSettingsForm::class);
    self::assertTrue($form['general']['ui']['#disabled']);

    $form_state = (new FormState())->setValues(['ui' => 1]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertTrue($this->config('graph.settings')->get('ui'));
    self::assertFalse($this->container->getParameter('graph.ui'));
  }

  /**
   * Disabling the UI removes the graph pages.
   */
  public function testPages(): void {
    $routes = $this->container->get('router.route_provider');
    $names = \array_keys(\iterator_to_array($routes->getAllRoutes()));
    self::assertSame([], \array_values(preg_grep('/^entity\..+\.graph$/', $names)));
    self::assertSame([], $routes->getRoutesByNames(['graph.node', 'graph.neighborhood']));

    $tasks = $this->container->get('plugin.manager.menu.local_task')->getDefinitions();
    self::assertSame([], \array_values(preg_grep('/^graph\.entity:/', \array_keys($tasks))));

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $article = Node::create(['type' => 'article', 'title' => 'Hello']);
    $article->save();
    $this->setUpCurrentUser([], ['access content', 'bypass node access']);
    $operations = $this->container->get('entity_type.manager')->getListBuilder('node')->getOperations($article);
    self::assertArrayNotHasKey('graph', $operations);

    // The admin pages, which manage config.
    foreach (['graph.status', 'graph.settings', 'entity.graph_preset.collection', 'graph.connections', 'graph.listeners', 'entity.graph.collection'] as $name) {
      self::assertNotSame([], $routes->getRoutesByNames([$name]), $name);
    }
  }

  /**
   * Tests that the UI services, hooks and permissions, and the Graph tab theme objects, are not in the container.
   *
   * The theme objects and the permission of the admin pages are in the container.
   */
  public function testContainer(): void {
    $ids = $this->container->getServiceIds();
    foreach ([
      GraphController::class,
      GraphTabHooks::class,
      GraphTabAccess::class,
      GraphRoutes::class,
      GraphRouteSubscriber::class,
      GraphRouteEnhancer::class,
      GraphNodeConverter::class,
      EntityGraphNodeRedirect::class,
    ] as $id) {
      self::assertNotContains($id, $ids);
    }

    $modules = $this->container->get('module_handler');
    self::assertFalse($modules->hasImplementations('entity_operation', 'graph'));
    self::assertFalse($modules->hasImplementations('local_tasks_alter', 'graph'));
    self::assertFalse($modules->hasImplementations('entity_access', 'graph'));

    // The Graph tab and map permissions are not defined. The permission to administer the graph is.
    $permissions = $this->container->get('user.permissions')->getPermissions();
    self::assertArrayHasKey('administer graph', $permissions);
    self::assertArrayNotHasKey('view entity graph', $permissions);
    self::assertArrayNotHasKey('view graph map', $permissions);

    $pinto = $this->container->get(PintoMapping::class);
    self::assertSame('graph_status', $pinto->getResource(Pinto\GraphStatus::class)->name());
    foreach ([UiPinto\GraphTab::class, UiPinto\GraphTabNodeLink::class] as $class) {
      try {
        $pinto->getResource($class);
        self::fail($class);
      }
      catch (PintoMissingObjectMapping) {
      }
    }
  }

}
