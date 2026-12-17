<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\FetchMedia;

/**
 * A message to fetch the oEmbed response of a remote media URL of the URL table, which a dispatch claimed.
 *
 * @see \Drupal\reachability\Messenger\FetchMedia\FetchMediaHandler
 *
 * @internal
 */
final readonly class FetchMedia {

  /**
   * @param string $hash
   *   The hash of the URL (`url_hash`).
   * @param \DateTimeImmutable $claimed
   *   The claim of the media fetch of the URL: when the dispatch claimed it. The fetch is skipped when the media fetch
   *   of the URL has another claim, or the claim ran out (Fetches::CLAIM_TTL).
   */
  public function __construct(
    public string $hash,
    public \DateTimeImmutable $claimed,
  ) {
  }

}
