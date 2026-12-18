<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

/**
 * @internal
 */
final class FetchFailedException extends \RuntimeException {

  /**
   * Creates the exception of a request that failed.
   *
   * @param \Throwable $previous
   *   The exception of the HTTP client.
   * @param string $reason
   *   Why there was no response, as a short sentence for the reports.
   */
  public static function of(\Throwable $previous, string $reason): self {
    return new self(
      message: $reason,
      previous: $previous,
    );
  }

}
