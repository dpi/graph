<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * A fetch a dispatch claimed: a URL, and what the fetch checks.
 *
 * @internal
 */
final readonly class ClaimedFetch {

  private function __construct(
    public string $hash,
    public FetchKind $kind,
  ) {
  }

  public static function of(string $hash, FetchKind $kind): self {
    return new self(
      hash: $hash,
      kind: $kind,
    );
  }

}
