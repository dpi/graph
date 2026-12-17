<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\FetchUrl;

/**
 * A message to fetch the page of a link of the URL table, which a dispatch claimed.
 *
 * @see \Drupal\reachability\Messenger\FetchUrl\FetchUrlHandler
 *
 * @internal
 */
final readonly class FetchUrl {

  /**
   * @param string $hash
   *   The hash of the URL (`url_hash`).
   * @param \DateTimeImmutable $claimed
   *   The claim of the link fetch of the URL: when the dispatch claimed it. The fetch is skipped when the link fetch of
   *   the URL has another claim, or the claim ran out (Fetches::CLAIM_TTL).
   */
  public function __construct(
    public string $hash,
    public \DateTimeImmutable $claimed,
  ) {
  }

}
