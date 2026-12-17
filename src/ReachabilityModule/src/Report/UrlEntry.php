<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;

/**
 * A URL in a report (UrlReport).
 *
 * @internal
 */
final readonly class UrlEntry {

  /**
   * @param string $url
   *   The canonical URL.
   * @param string $host
   *   The host of the URL, lower case and without `www.`.
   * @param string $provider
   *   The remote provider, such as `youtube`, or `web` for any other page.
   * @param int $created
   *   When a sync first found the URL, as a Unix timestamp.
   * @param list<\Drupal\reachability\Report\Origin> $origins
   *   Where the site uses the URL, in origin id order.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the remote node of the URL, or NULL when the site has no graph page.
   * @param int|null $fetched
   *   When the URL was last fetched, as a Unix timestamp, or NULL when the URL was never fetched.
   * @param int|null $status
   *   The HTTP status code of the last fetch, 0 when the last fetch had no response, or NULL when the URL was never
   *   fetched.
   */
  public function __construct(
    public string $url,
    public string $host,
    public string $provider,
    public int $created,
    public array $origins,
    public ?Url $graph,
    public ?int $fetched = NULL,
    public ?int $status = NULL,
  ) {
  }

  /**
   * Gets the class of the status of the last fetch, such as a success (2xx).
   */
  public function statusClass(): FetchStatus {
    return FetchStatus::of($this->status);
  }

  /**
   * Gets the status of the last fetch as text: the HTTP status code, "No response" or "Not fetched".
   */
  public function statusText(): string|\Stringable {
    return match ($this->status) {
      NULL => new TranslatableMarkup('Not fetched'),
      0 => new TranslatableMarkup('No response'),
      default => (string) $this->status,
    };
  }

}
