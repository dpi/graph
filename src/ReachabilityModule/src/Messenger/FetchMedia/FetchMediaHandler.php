<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\FetchMedia;

use Drupal\reachability\Fetch\Fetcher\MediaFetcher;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Fetch\FetchRunner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Fetches the oEmbed response of remote media a dispatch claimed (MediaFetcher), records the fetch, and frees the host.
 *
 * The fetch is run as a fetch of a link is (FetchRunner): the claim, the fetch interval, the host interval and the log
 * are the same. Never sends a message: the dispatch sends each fetch.
 *
 * @see \Drupal\reachability\Messenger\FetchMedia\FetchMedia
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class FetchMediaHandler {

  public function __construct(
    private FetchRunner $runner,
    private MediaFetcher $fetcher,
  ) {
  }

  public function __invoke(FetchMedia $message): void {
    $this->runner->run(
        hash: $message->hash,
        kind: FetchKind::Media,
        claimed: $message->claimed,
        fetch: $this->fetcher->fetch(...),
    );
  }

}
