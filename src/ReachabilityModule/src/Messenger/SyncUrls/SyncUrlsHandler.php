<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\SyncUrls;

use Drupal\reachability\Sync\NoGraphException;
use Drupal\reachability\Sync\UrlSync;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Triggers a full sync of the graph to the URL table.
 *
 * @see \Drupal\reachability\Messenger\SyncUrls\SyncUrls
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class SyncUrlsHandler {

  public function __construct(
    private UrlSync $sync,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public function __invoke(SyncUrls $message): void {
    try {
      $result = $this->sync->sync();
    }
    catch (NoGraphException $e) {
      throw new UnrecoverableMessageHandlingException($e->getMessage(), previous: $e);
    }

    if ($result === NULL) {
      $this->logger->info('The URLs were not synced: another sync is running.');
      return;
    }
    $this->logger->info('Synced the URLs of the @graph graph: @added added, @removed removed, @changed with other origins, @total in all.', [
      '@graph' => $result->graph,
      '@added' => $result->added,
      '@removed' => $result->removed,
      '@changed' => $result->changed,
      '@total' => $result->total(),
    ]);
  }

}
