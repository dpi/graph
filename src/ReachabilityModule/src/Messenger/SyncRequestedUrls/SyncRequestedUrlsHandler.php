<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\SyncRequestedUrls;

use Drupal\reachability\Sync\NoGraphException;
use Drupal\reachability\Sync\SyncRequest;
use Drupal\reachability\Sync\UrlSync;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Syncs every URL when a sync was requested (SyncRequest).
 *
 * - Nothing is read from the graph when no request waits.
 * - A sync that succeeds removes the request (UrlSync::sync()).
 * - The request keeps waiting when another sync is running, and when the sync fails. The next message tries again.
 * - The request is removed when there is no graph, because each retry would fail the same way.
 *
 * @see \Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrls
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SyncRequestedUrlsHandler {

  public function __construct(
    private SyncRequest $request,
    private UrlSync $sync,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public function __invoke(SyncRequestedUrls $message): void {
    $token = $this->request->token();
    if ($token === NULL) {
      return;
    }

    try {
      $result = $this->sync->sync();
    }
    catch (NoGraphException $e) {
      $this->request->fulfil($token);
      throw new UnrecoverableMessageHandlingException($e->getMessage(), previous: $e);
    }
    if ($result === NULL) {
      $this->logger->info('The requested sync of the URLs waits: another sync is running.');
      return;
    }
    $this->logger->info('Synced the URLs of the @graph graph, as requested: @added added, @removed removed, @changed with other origins, @total in all.', [
      '@graph' => $result->graph,
      '@added' => $result->added,
      '@removed' => $result->removed,
      '@changed' => $result->changed,
      '@total' => $result->total(),
    ]);
  }

}
