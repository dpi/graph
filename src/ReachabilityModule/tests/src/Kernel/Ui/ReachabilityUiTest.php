<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel\Ui;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\reachability\Export;
use Drupal\reachability\Fetch\FetchRunner;
use Drupal\reachability\Form\ReachabilitySettingsForm;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Routing\EntityNodeConverter;
use Drupal\reachability\Routing\HistoryRoutes;
use Drupal\reachability\Routing\ReportRouteEnhancer;
use Drupal\reachability\Routing\ReportRoutes;
use Drupal\reachability\Routing\ReportUrlValueResolver;
use Drupal\reachability\Routing\UrlFilterValueResolver;
use Drupal\reachability\Sync\UrlSync;
use Drupal\reachability\Ui\Hook\EntityTabs;
use Drupal\reachability\Ui\Hook\MediaOperations;
use Drupal\reachability\Ui\Hook\ReportLinks;
use Drupal\reachability\Ui\Hook\TabStatus;
use Drupal\reachability\Ui\ReachabilityUiPass;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;
use Pinto\Exception\PintoMissingObjectMapping;
use Pinto\PintoMapping;
use function Safe\preg_grep;

/**
 * Tests that disabling the UI (reachability.ui) removes the UI.
 *
 * With the UI disabled, the reports, the exports, the history of a URL, and the Reachability tabs and operations are
 * gone. The UI services, hooks and theme hooks are not in the container. The settings page, the permissions, the sync
 * and the fetches still exist. ReportsTest has the UI enabled, the default.
 */
#[Attributes\CoversClass(ReachabilityUiPass::class)]
#[Attributes\CoversClass(ReportRoutes::class)]
#[Attributes\CoversClass(ReportLinks::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReachabilityUiTest extends KernelTestBase {

  use UserCreationTrait;

  protected static $modules = ['system', 'user', 'field', 'text', 'filter', 'node', 'pinto', 'graph', 'sm', 'reachability'];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
    $container->setParameter(ReachabilityUiPass::PARAMETER, FALSE);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installConfig(['system', 'node', 'graph', 'reachability']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that the parameter overrides the choice on the settings page.
   *
   * The UI is disabled although the config enables the UI. The choice is not available on the page, and saving the
   * page does not change the config.
   */
  public function testParameterOverride(): void {
    self::assertTrue($this->config('reachability.settings')->get('ui'));
    self::assertFalse($this->container->getParameter(ReachabilityUiPass::PARAMETER));
    self::assertTrue($this->container->getParameter(ReachabilityUiPass::SET_BY_PARAMETER));

    $form = $this->container->get('form_builder')->getForm(ReachabilitySettingsForm::class);
    self::assertTrue($form['ui']['#disabled']);
    self::assertTrue($form['ui']['#default_value']);

    $form_state = (new FormState())->setValues(['ui' => NULL, 'graph' => '', 'sync-interval' => '86400', 'fetch-interval' => '86400', 'host-interval' => '12', 'fetch-concurrency' => '20', 'fetch-keep' => '10', 'fetch-max-age' => '7776000']);
    $this->container->get('form_builder')->submitForm(ReachabilitySettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertTrue($this->config('reachability.settings')->get('ui'));
    self::assertFalse($this->container->getParameter(ReachabilityUiPass::PARAMETER));
  }

  /**
   * Tests that the only page of the module is the settings page.
   */
  public function testPages(): void {
    $routes = $this->container->get('router.route_provider');
    $names = \array_keys(\iterator_to_array($routes->getAllRoutes()));
    self::assertSame(['reachability.settings'], \array_values(preg_grep('/reachability/', $names)));
    // The graph UI is enabled, so only the reachability UI removes the Reachability tab of an entity.
    self::assertNotSame([], $routes->getRoutesByNames(['entity.node.graph', 'graph.node']));

    $links = \array_keys($this->container->get('plugin.manager.menu.link')->getDefinitions());
    self::assertSame(['reachability.settings'], \array_values(preg_grep('/^reachability\./', $links)));

    $tasks = \array_keys($this->container->get('plugin.manager.menu.local_task')->getDefinitions());
    self::assertSame([], \array_values(preg_grep('/^reachability\./', $tasks)));

    $actions = \array_keys($this->container->get('plugin.manager.menu.local_action')->getDefinitions());
    self::assertSame([], \array_values(preg_grep('/^reachability\.export/', $actions)));

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $article = Node::create(['type' => 'article', 'title' => 'Hello']);
    $article->save();
    $this->setUpCurrentUser([], ['access content', 'bypass node access', 'view entity graph']);
    $operations = $this->container->get('entity_type.manager')->getListBuilder('node')->getOperations($article);
    self::assertArrayHasKey('graph', $operations);
    self::assertArrayNotHasKey('reachability', $operations);
  }

  /**
   * Tests that the UI services, hooks and theme objects are not in the container.
   *
   * The sync, the fetches, the status report entry and every permission are in the container.
   */
  public function testContainer(): void {
    $ids = $this->container->getServiceIds();
    foreach ([
      Reports\EnabledReports::class,
      Reports\UrlReport::class,
      Reports\UrlReportTable::class,
      Reports\UrlHistories::class,
      Reports\EntityUrls::class,
      Reports\UrlUses::class,
      Reports\Controller\LinksController::class,
      Reports\Controller\MediaController::class,
      Reports\Controller\UrlHistoryController::class,
      Reports\Controller\EntityReachabilityController::class,
      Reports\Controller\UsedByController::class,
      Export\ReportExporter::class,
      Export\ExportRoutes::class,
      Export\Controller\ExportController::class,
      ReportRoutes::class,
      HistoryRoutes::class,
      ReportRouteEnhancer::class,
      EntityNodeConverter::class,
      UrlFilterValueResolver::class,
      ReportUrlValueResolver::class,
      EntityTabs::class,
      MediaOperations::class,
      ReportLinks::class,
      TabStatus::class,
    ] as $id) {
      self::assertNotContains($id, $ids);
    }
    self::assertContains(UrlSync::class, $ids);
    self::assertContains(FetchRunner::class, $ids);

    $modules = $this->container->get('module_handler');
    self::assertFalse($modules->hasImplementations('entity_operation', 'reachability'));
    self::assertFalse($modules->hasImplementations('local_tasks_alter', 'reachability'));
    self::assertFalse($modules->hasImplementations('menu_local_tasks_alter', 'reachability'));
    self::assertFalse($modules->hasImplementations('menu_links_discovered_alter', 'reachability'));
    self::assertTrue($modules->hasImplementations('runtime_requirements', 'reachability'));

    // Every permission is defined, so a role keeps the permission of a report while the UI is disabled.
    $permissions = $this->container->get('user.permissions')->getPermissions();
    self::assertArrayHasKey('administer reachability', $permissions);
    foreach (Reports\ReachabilityReport::cases() as $report) {
      self::assertArrayHasKey($report->permission(), $permissions);
    }

    $pinto = $this->container->get(PintoMapping::class);
    foreach ([Reports\Pinto\LinksReport::class, Reports\Pinto\UrlHistoryBlock::class] as $class) {
      try {
        $pinto->getThemeDefinition($class);
        self::fail($class);
      }
      catch (PintoMissingObjectMapping) {
      }
    }
  }

}
