<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The graph that the file audit reports read.
 *
 * The audited graph is the `graph` setting of auditfiles.settings. Without that setting, the audited graph is the
 * `default-graph` setting of graph.settings. AuditfilesServiceProvider builds the audited graph and the graph store
 * (STORE) into the container, so no config is read at runtime.
 *
 * @internal
 */
final readonly class AuditedGraph {

  /**
   * The container parameter of the audited graph (AuditfilesServiceProvider::fromStorage()).
   */
  public const PARAMETER = 'auditfiles.audited_graph';

  /**
   * The service id of the audited graph store, which the reports read.
   */
  public const STORE = 'auditfiles.graph_store';

  /**
   * @param array{id: string, connection: string, namespace: ?string, sources: list<string>}|null $graph
   *   The audited graph, as built into the container. NULL when there is no audited graph.
   */
  public function __construct(
    #[Autowire(param: self::PARAMETER)]
    private ?array $graph,
  ) {
  }

  /**
   * Gets the id of the audited graph, or NULL when there is no audited graph.
   */
  public function id(): ?string {
    return $this->graph['id'] ?? NULL;
  }

  /**
   * Checks whether the audited graph has a source, by source name.
   */
  public function hasSource(string $source): bool {
    return \in_array($source, $this->graph['sources'] ?? [], TRUE);
  }

}
