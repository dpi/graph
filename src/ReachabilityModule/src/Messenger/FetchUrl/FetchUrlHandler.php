<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\FetchUrl;

use Drupal\reachability\Fetch\Fetcher\LinkFetcher;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Fetch\FetchRunner;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Fetches the page of a link a dispatch claimed (LinkFetcher), records the fetch, and frees the host (FetchRunner).
 *
 * Never sends a message: the dispatch sends each fetch.
 *
 * @see \Drupal\reachability\Messenger\FetchUrl\FetchUrl
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class FetchUrlHandler {

  public function __construct(
    private FetchRunner $runner,
    private LinkFetcher $fetcher,
  ) {
  }

  public function __invoke(FetchUrl $message): void {
    $this->runner->run(
      hash: $message->hash,
      kind: FetchKind::Link,
      claimed: $message->claimed,
      fetch: $this->fetcher->fetch(...),
    );
  }

}
