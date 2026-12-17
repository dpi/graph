<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

/**
 * The limits of the HTTP request of a fetch of either kind: the timeouts, and how many redirects are followed.
 *
 * @internal
 */
final class FetchRequest {

  /**
   * How long a fetch waits for a response, in seconds.
   */
  public const TIMEOUT = 30;

  /**
   * How long a fetch waits to connect, in seconds.
   */
  public const CONNECT_TIMEOUT = 10;

  /**
   * How many redirects a fetch follows.
   */
  public const MAX_REDIRECTS = 10;

  private function __construct() {
  }

}
