<?php

declare(strict_types=1);

namespace Drupal\graph\Sync;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\DependencyInjection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\Graph;

/**
 * Lists the graphs kept up to date as content is saved, with the store of each.
 *
 * These are the graphs with GraphUpdates::Live. GraphSyncHooks and EntityGraphSyncQueue write to them. With no live
 * graph, saving content changes no graph.
 *
 * A graph is stored in the adapter of the graph connection (GraphServiceRegistrar::ADAPTERS), in the graph namespace
 * when the graph has one.
 *
 * @internal
 */
final readonly class LiveGraphs {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private DependencyInjection\GraphAdapterLocator $adapters,
  ) {
  }

  /**
   * Checks whether any graph is kept up to date as content is saved.
   */
  public function any(): bool {
    return $this->graphs() !== [];
  }

  /**
   * Gets the store of a graph.
   *
   * @throws \Throwable
   *   When the graph connection cannot be built, or does not accept the graph namespace.
   */
  public function store(Graph $graph): AdapterGraphStore {
    $adapter = $this->adapters->get($graph->connection());

    return new AdapterGraphStore($graph->namespace() === NULL ? $adapter : $adapter->withNamespace($graph->namespace()));
  }

  /**
   * @return array<string, \Drupal\graph\Entity\Graph>
   *   The graphs kept up to date as content is saved, keyed by id.
   */
  public function graphs(): array {
    $graphs = [];
    foreach ($this->entityTypeManager->getStorage('graph')->loadMultiple() as $id => $graph) {
      if ($graph instanceof Graph && $graph->updates() === GraphUpdates::Live) {
        $graphs[(string) $id] = $graph;
      }
    }

    return $graphs;
  }

}
