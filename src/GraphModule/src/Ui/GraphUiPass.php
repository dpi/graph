<?php

declare(strict_types=1);

namespace Drupal\graph\Ui;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\graph\GraphServiceProvider;
use Drupal\graph\Ui\Controller\EntityGraphController;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\Controller\GraphNeighborhoodController;
use Drupal\graph\Ui\Hook\GraphTabHooks;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\ParamConverter\PresetConverter;
use Drupal\graph\Ui\Redirect\EntityGraphNodeRedirect;
use Drupal\graph\Ui\Redirect\GraphNodeRedirectInterface;
use Drupal\graph\Ui\Routing\GraphRouteEnhancer;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\graph\Ui\Routing\GraphRouteSubscriber;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Registers the UI services, hooks and theme objects when the UI is enabled.
 *
 * The graph.ui parameter decides whether the UI is enabled, and is resolved here from the parameter or from config.
 * With the UI disabled, none of the UI services, hooks or Graph tab theme objects are in the container.
 *
 * Nothing in the UI is found by discovery:
 * - the services are not in graph.services.yml.
 * - the hooks are outside the Hook namespace that the core HookCollectorPass scans.
 * - the theme objects are outside the Pinto namespace that Pinto scans.
 *
 * The site services.yml, which may set graph.ui, is loaded after register() of the module. So the UI is registered in a
 * compiler pass, in two steps (GraphServiceProvider):
 *
 * - services(): registers the services, with the tags, and the theme objects (pinto.lists). Runs before the passes that
 *   collect tagged services, and before the Pinto pass.
 * - hooks(): registers the hooks of each hook class (#[Hook]). Runs after HookCollectorPass collects the other module
 *   hooks, and before HookCollectorKeyValueWritePass stores the hooks.
 *
 * @internal
 */
final readonly class GraphUiPass implements CompilerPassInterface {

  /**
   * The UI services, keyed by class, with the tags of each service. Each service is autowired.
   */
  private const SERVICES = [
    GraphController::class => [],
    EntityGraphController::class => [],
    GraphNeighborhoodController::class => [],
    GraphRoutes::class => [],
    GraphRouteSubscriber::class => ['event_subscriber'],
    GraphRouteEnhancer::class => ['route_enhancer'],
    GraphNodeConverter::class => ['paramconverter'],
    PresetConverter::class => ['paramconverter'],
    EntityGraphNodeRedirect::class => [GraphNodeRedirectInterface::TAG],
    GraphTabHooks::class => [],
    GraphTabAccess::class => [],
  ];

  /**
   * The UI hook classes.
   */
  private const HOOKS = [GraphTabHooks::class];

  private function __construct(
    private bool $hooks,
  ) {
  }

  /**
   * Creates the step that registers the UI services and theme objects.
   */
  public static function services(): self {
    return new self(hooks: FALSE);
  }

  /**
   * Creates the step that registers the UI hooks.
   */
  public static function hooks(): self {
    return new self(hooks: TRUE);
  }

  public function process(ContainerBuilder $container): void {
    if (!$this->hooks) {
      self::resolve($container);
    }
    if ($container->getParameter('graph.ui') === FALSE) {
      return;
    }

    if ($this->hooks) {
      $this->registerHooks($container);
      return;
    }

    foreach (self::SERVICES as $class => $tags) {
      $definition = $container->register($class, $class)->setAutowired(TRUE);
      foreach ($tags as $tag) {
        $definition->addTag($tag);
      }
    }

    $lists = $container->hasParameter('pinto.lists') ? $container->getParameter('pinto.lists') : [];
    $container->setParameter('pinto.lists', [...(\is_array($lists) ? $lists : []), Pinto\GraphTabList::class]);
  }

  /**
   * Resolves whether the UI is enabled, and sets graph.ui and graph.ui_set_by_parameter.
   *
   * The UI is disabled when the site services.yml sets graph.ui to FALSE. Otherwise graph.ui is TRUE, the default in
   * graph.services.yml, and the choice on the Settings page (graph.settings ui) decides. The UI is enabled unless
   * disabled there. graph.ui_set_by_parameter is TRUE when the parameter disabled the UI.
   */
  private static function resolve(ContainerBuilder $container): void {
    $setByParameter = $container->hasParameter('graph.ui') && $container->getParameter('graph.ui') === FALSE;
    $container->setParameter('graph.ui', !$setByParameter && GraphServiceProvider::fromConfig('ui') !== FALSE);
    $container->setParameter('graph.ui_set_by_parameter', $setByParameter);
  }

  /**
   * Adds each #[Hook] method of the UI hook classes to the hooks HookCollectorPass collected for the module.
   */
  private function registerHooks(ContainerBuilder $container): void {
    $hookData = $container->getParameter('.hook_data');
    \assert(\is_array($hookData));
    foreach (self::HOOKS as $class) {
      foreach ((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
        foreach ($method->getAttributes(Hook::class) as $attribute) {
          $hook = $attribute->newInstance();
          $hookData['hook_list'][$hook->hook][$class . '::' . ($hook->method !== '' ? $hook->method : $method->getName())] = 'graph';
        }
      }
    }
    $container->setParameter('.hook_data', $hookData);
  }

}
