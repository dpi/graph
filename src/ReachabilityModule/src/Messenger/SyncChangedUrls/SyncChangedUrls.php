<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\SyncChangedUrls;

/**
 * A message to sync the URLs that a change of some graph nodes can change.
 *
 * @see \Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrlsHandler
 *
 * @internal
 */
final readonly class SyncChangedUrls {

  /**
   * @param string $graph
   *   The id of the graph that changed.
   * @param list<string> $nodes
   *   The ids of the graph nodes that the changes involve (GraphSyncedEvent::nodes()).
   */
  public function __construct(
    public string $graph,
    public array $nodes,
  ) {
  }

}
