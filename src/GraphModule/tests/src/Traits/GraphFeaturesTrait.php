<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Entity\Graph;

/**
 * Enables features for a test, the same way the Features page does.
 *
 * A graph enables the features, so the site dispatcher has the features, and the container is rebuilt. A feature that
 * no graph enables is disabled.
 *
 * Kernel tests do not run hook_install(), so a test site has no graph, and no features, until the test enables
 * features.
 */
trait GraphFeaturesTrait {

  /**
   * The graph the test enables features with.
   *
   * The graph is stored in a separate namespace, so the graph features are not merged with the features of a graph the
   * test adds.
   */
  protected static string $featuresGraph = 'features';

  /**
   * Enables the given features, and disables the other features.
   *
   * NULL enables the features enabled by default.
   *
   * @phpstan-param list<string>|null $ids
   */
  protected function enableFeatures(?array $ids = NULL): void {
    $graph = Graph::load(self::$featuresGraph) ?? Graph::create([
      'id' => self::$featuresGraph,
      'label' => 'Features',
      'connection' => 'drupal',
      'namespace' => self::$featuresGraph,
    ]);
    $graph->setListeners($ids ?? Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault())->save();
    $this->container->get('kernel')->rebuildContainer();
  }

  /**
   * Enables or disables a feature, and keeps the other features as the test has them.
   */
  protected function setFeature(string $id, bool $enabled): void {
    $features = Graph::load(self::$featuresGraph)?->listeners() ?? Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault();
    $this->enableFeatures($enabled ? [...$features, $id] : \array_values(\array_diff($features, [$id])));
  }

  /**
   * Disables the given features, and enables the other features enabled by default.
   *
   * @phpstan-param list<string> $ids
   */
  protected function disableFeatures(array $ids): void {
    $this->enableFeatures(\array_values(\array_diff(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), $ids)));
  }

}
