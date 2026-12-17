<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * The outcome of one fetch of a URL: the HTTP status, or why there was no response.
 *
 * @internal
 */
final readonly class FetchResult {

  /**
   * The status of a response that tells the client to slow down: 429 Too Many Requests.
   */
  public const TOO_MANY_REQUESTS = 429;

  /**
   * @param int<0, 599> $status
   *   The HTTP status code of the response, after redirects, or 0 when there was no response.
   * @param string|null $error
   *   Why there was no response, such as a timeout, or NULL for a response.
   */
  private function __construct(
    public int $status,
    public ?string $error = NULL,
  ) {
  }

  /**
   * Creates the result of a response.
   *
   * @phpstan-param int<0, 599> $status
   */
  public static function response(int $status): self {
    return new self(status: $status);
  }

  /**
   * Creates the result of a fetch without a response.
   */
  public static function failed(string $error): self {
    return new self(
      status: 0,
      error: \mb_substr($error, 0, 255),
    );
  }

  /**
   * Gets whether the host waits one host interval from the end of the fetch, not the start.
   *
   * The host waits after a fetch without a response, or with a response that tells the client to slow down.
   */
  public function holdsHost(): bool {
    return $this->error !== NULL || $this->status === self::TOO_MANY_REQUESTS;
  }

}
