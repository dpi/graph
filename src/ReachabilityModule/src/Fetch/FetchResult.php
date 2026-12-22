<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

use Drupal\reachability\Fetch\Fetcher\FetchFailedException;
use Drupal\reachability\Fetch\Fetcher\FetchFailure;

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
   * @param \Drupal\reachability\Fetch\FetchRedirects $redirects
   *   The URLs that the fetch was redirected to, in order. A fetch that failed after a redirect has the redirects that
   *   the fetch followed. A media fetch has no redirects.
   * @param string|null $error
   *   Why there was no response, such as a timeout, or NULL for a response.
   * @param string|null $detail
   *   The message of the HTTP client, for the log only, or NULL.
   */
  private function __construct(
    public int $status,
    public FetchRedirects $redirects,
    public ?string $error = NULL,
    public ?string $detail = NULL,
  ) {
  }

  /**
   * Creates the result of a response.
   *
   * $redirects is NULL when the fetch followed no redirect.
   *
   * @phpstan-param int<0, 599> $status
   */
  public static function response(int $status, ?FetchRedirects $redirects = NULL): self {
    return new self(
      status: $status,
      redirects: $redirects ?? FetchRedirects::none(),
    );
  }

  /**
   * Creates the result of a fetch without a response.
   *
   * @param string $error
   *   Why there was no response, as a short sentence for the reports.
   * @param string|null $detail
   *   The message of the HTTP client, for the log only, or NULL.
   * @param \Drupal\reachability\Fetch\FetchRedirects|null $redirects
   *   The URLs that the fetch was redirected to before the fetch failed, or NULL when the fetch followed no redirect.
   */
  public static function failed(string $error, ?string $detail = NULL, ?FetchRedirects $redirects = NULL): self {
    return new self(
      status: 0,
      redirects: $redirects ?? FetchRedirects::none(),
      error: \mb_substr($error, 0, 255),
      detail: $detail,
    );
  }

  /**
   * Creates the result of a fetch that threw: why there was no response, and the message of the exception for the log.
   *
   * The message of FetchFailedException is why, and its previous exception is of the HTTP client. The result has the
   * redirects of FetchFailedException.
   */
  public static function threw(\Throwable $e): self {
    if ($e instanceof FetchFailedException) {
      return self::failed($e->getMessage(), $e->getPrevious()?->getMessage(), $e->redirects);
    }

    return self::failed(FetchFailure::describe($e), $e->getMessage());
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
