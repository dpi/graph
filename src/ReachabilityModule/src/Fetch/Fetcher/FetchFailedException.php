<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

use Drupal\reachability\Fetch\FetchRedirects;

/**
 * @internal
 */
final class FetchFailedException extends \RuntimeException {

  private function __construct(
    string $message,
    \Throwable $previous,
    public readonly FetchRedirects $redirects,
  ) {
    parent::__construct($message, previous: $previous);
  }

  /**
   * Creates the exception of a request that failed.
   *
   * @param \Throwable $previous
   *   The exception of the HTTP client.
   * @param string $reason
   *   Why there was no response, as a short sentence for the reports.
   * @param \Drupal\reachability\Fetch\FetchRedirects $redirects
   *   The URLs that the request was redirected to before the request failed, in order.
   */
  public static function of(\Throwable $previous, string $reason, FetchRedirects $redirects): self {
    return new self(
      message: $reason,
      previous: $previous,
      redirects: $redirects,
    );
  }

}
