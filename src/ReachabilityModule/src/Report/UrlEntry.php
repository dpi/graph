<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\StringTranslation\PluralTranslatableMarkup;
use Drupal\Core\Url;
use Drupal\reachability\Fetch\FetchRedirects;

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
   *   The host of the URL, lower case.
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
   * @param string|null $hash
   *   The hash of the URL, the key of the URL table, or NULL when not read.
   * @param \Dpi\Graph\Bridge\Drupal\Revision\RevisionStates|null $revisions
   *   The revision states the site uses the URL in, or NULL when not read.
   * @param int<0, max> $fetches
   *   How many fetches of the URL are kept, of the kind of the report.
   * @param \Drupal\reachability\Fetch\FetchRedirects|null $redirects
   *   The redirects that the last fetch followed, in order, or NULL when not read.
   * @param string|null $finalUrlHash
   *   The hash of the final URL of the last fetch, the same hash that the URL table has for a tracked URL of the final
   *   URL. NULL when the last fetch followed no redirect, or when not read.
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
    public ?string $hash = NULL,
    public ?Bridge\Revision\RevisionStates $revisions = NULL,
    public int $fetches = 0,
    public ?FetchRedirects $redirects = NULL,
    public ?string $finalUrlHash = NULL,
  ) {
  }

  /**
   * Gets the entry with other revision states.
   */
  public function withRevisions(Bridge\Revision\RevisionStates $revisions): self {
    return clone($this, ['revisions' => $revisions]);
  }

  /**
   * Gets the origins that are media items, in the order of the origins.
   *
   * @phpstan-return list<\Drupal\reachability\Report\Origin>
   */
  public function mediaItems(): array {
    return \array_filter($this->origins, static fn(Origin $origin): bool => $origin->isMediaItem()) |> \array_values(...);
  }

  /**
   * Gets the origins of the Media report that use the URL without a media item, in the order of the origins.
   *
   * An example is a page with the video in a video embed field.
   *
   * @phpstan-return list<\Drupal\reachability\Report\Origin>
   */
  public function withoutMediaItem(): array {
    return \array_filter($this->origins, static fn(Origin $origin): bool => !$origin->isMediaItem()) |> \array_values(...);
  }

  /**
   * Gets the text that stands for the uses without a media item in the Media report and the export.
   *
   * @return \Drupal\Core\StringTranslation\PluralTranslatableMarkup|null
   *   The text, such as "2 uses without a media item". NULL when every origin is a media item.
   */
  public function withoutMediaItemLabel(): ?PluralTranslatableMarkup {
    $count = \count($this->withoutMediaItem());

    return $count === 0 ? NULL : new PluralTranslatableMarkup($count, '1 use without a media item', '@count uses without a media item');
  }

  /**
   * Gets the URL of the last response of the last fetch, or NULL when the last fetch followed no redirect.
   */
  public function finalUrl(): ?string {
    return $this->redirects?->finalUrl();
  }

  /**
   * Gets the status of the redirect that led to the final URL of the last fetch, such as 301.
   *
   * @return int<100, 599>|null
   *   The status, or NULL when the last fetch followed no redirect, or when the status was not recorded.
   */
  public function finalRedirectStatus(): ?int {
    return $this->redirects?->last()?->status;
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
    return FetchStatus::text($this->status);
  }

}
