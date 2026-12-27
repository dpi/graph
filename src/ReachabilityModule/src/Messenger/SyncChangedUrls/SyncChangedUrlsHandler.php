<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\SyncChangedUrls;

use Dpi\Graph\Id\NodeId;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\Sync\SyncRequest;
use Drupal\reachability\Sync\UrlSync;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Syncs the URLs that a change of some graph nodes can change (UrlSync::syncNodes()).
 *
 * - The message is skipped when the graph of the message is no longer the checked graph.
 * - A sync of every URL is requested (SyncRequest) when another sync is running, and when the sync fails. The message
 *   is not retried.
 *
 * @see \Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrls
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SyncChangedUrlsHandler {

  public function __construct(
    private CheckedGraph $checkedGraph,
    private UrlSync $sync,
    private SyncRequest $request,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public function __invoke(SyncChangedUrls $message): void {
    if ($this->checkedGraph->graph()?->id() !== $message->graph) {
      return;
    }

    try {
      $result = $this->sync->syncNodes(\array_map(NodeId::of(...), $message->nodes));
    }
    catch (\Throwable $e) {
      $this->request->request();
      $this->logger->error('The URLs of the changed content were not synced, so a sync of every URL is requested: @message', ['@message' => $e->getMessage()]);
      return;
    }
    if ($result === NULL) {
      $this->request->request();
      $this->logger->info('The URLs of the changed content were not synced, because another sync is running. A sync of every URL is requested.');
      return;
    }
    if ($result->added + $result->removed + $result->changed > 0) {
      $this->logger->info('Synced the URLs of the changed content of the @graph graph: @added added, @removed removed, @changed with other origins.', [
        '@graph' => $result->graph,
        '@added' => $result->added,
        '@removed' => $result->removed,
        '@changed' => $result->changed,
      ]);
    }
  }

}
