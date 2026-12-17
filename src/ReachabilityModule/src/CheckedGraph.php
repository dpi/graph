<?php

declare(strict_types=1);

namespace Drupal\reachability;

use Dpi\Graph\GraphStoreInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\LiveGraphs;
use Drupal\reachability\Settings\ReachabilitySettings;

/**
 * Finds the graph that the URLs to check are read from.
 *
 * The checked graph is the `graph` setting of reachability.settings. Without that setting, the checked graph is the
 * `default-graph` setting of graph.settings. The graph is read when a sync runs, so a change of either setting applies
 * to the next sync without a container rebuild.
 *
 * @internal
 */
final readonly class CheckedGraph {

  public function __construct(
    private ReachabilitySettings $settings,
    private ConfigFactoryInterface $configFactory,
    private EntityTypeManagerInterface $entityTypeManager,
    private LiveGraphs $liveGraphs,
  ) {
  }

  /**
   * Gets the checked graph.
   *
   * Returns NULL when neither setting names a graph, or the named graph does not exist.
   */
  public function graph(): ?Graph {
    $id = $this->settings->graph() ?? $this->defaultGraph();
    $graph = $id === NULL ? NULL : $this->entityTypeManager->getStorage('graph')->load($id);

    return $graph instanceof Graph ? $graph : NULL;
  }

  /**
   * Gets the store of a graph: the adapter of the graph connection, in the graph namespace.
   *
   * @throws \Throwable
   *   When the graph connection cannot be built, or does not accept the graph namespace.
   */
  public function store(Graph $graph): GraphStoreInterface {
    return $this->liveGraphs->store($graph);
  }

  private function defaultGraph(): ?string {
    $id = $this->configFactory->get('graph.settings')->get('default-graph');

    return \is_string($id) && $id !== '' ? $id : NULL;
  }

}
