<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * Filters the URLs of a report by host, provider, text the URL contains, the status of the last fetch, whether the last
 * fetch was redirected, and the revision state the site uses the URL in.
 *
 * @internal
 */
final readonly class UrlFilter {

  /**
   * The URL query key of the host.
   */
  public const HOST = 'host';

  /**
   * The URL query key of the provider.
   */
  public const PROVIDER = 'provider';

  /**
   * The URL query key of the search.
   */
  public const SEARCH = 'search';

  /**
   * The URL query key of the status.
   */
  public const STATUS = 'status';

  /**
   * The URL query key of the revision state.
   */
  public const REVISION = 'revision';

  /**
   * The URL query key of the redirected filter, with the value `yes` or `no`.
   */
  public const REDIRECTED = 'redirected';

  /**
   * The URL query keys of the filter.
   */
  public const KEYS = [
    self::HOST,
    self::PROVIDER,
    self::SEARCH,
    self::STATUS,
    self::REVISION,
    self::REDIRECTED,
  ];

  /**
   * The host, lower case, or NULL for every host.
   */
  public ?string $host;

  /**
   * The provider, lower case, such as `youtube` or `web`, or NULL for every provider.
   */
  public ?string $provider;

  /**
   * The text the URL contains, or NULL for every URL.
   */
  public ?string $search;

  /**
   * The status of the last fetch, or NULL for every status.
   *
   * A class of statuses (FetchStatus), such as `4xx` or `not-fetched`, or an HTTP status code, such as `404`.
   */
  public FetchStatus|int|null $status;

  /**
   * The revision state the site uses the URL in, or NULL for every state recorded.
   */
  public ?Bridge\Revision\RevisionState $revision;

  /**
   * Whether the last fetch was redirected, or NULL for every URL.
   *
   * TRUE selects the URLs with a last fetch that was redirected. FALSE selects the URLs with a last fetch that followed
   * no redirect. A URL never fetched matches neither value.
   */
  public ?bool $redirected;

  public function __construct(
    ?string $host = NULL,
    ?string $search = NULL,
    ?string $status = NULL,
    ?string $provider = NULL,
    ?string $revision = NULL,
    ?string $redirected = NULL,
  ) {
    $this->revision = ($revision ?? '') |> \trim(...) |> Bridge\Revision\RevisionState::tryFrom(...);
    $this->redirected = match (($redirected ?? '') |> \trim(...) |> \strtolower(...)) {
      'yes' => TRUE,
      'no' => FALSE,
      default => NULL,
    };
    $host = \strtolower(\trim($host ?? ''));
    $provider = ($provider ?? '') |> \trim(...) |> \strtolower(...);
    $search = \trim($search ?? '');
    $this->host = $host === '' ? NULL : $host;
    $this->provider = $provider === '' ? NULL : $provider;
    $this->search = $search === '' ? NULL : $search;
    $status = \trim($status ?? '');
    $this->status = FetchStatus::tryFrom($status) ?? (\preg_match('/^[1-5]\d\d$/', $status) === 1 ? (int) $status : NULL);
  }

  /**
   * Reads the filter from the URL query of a page.
   *
   * A value that is not text is skipped.
   *
   * @phpstan-param array<mixed> $query
   */
  public static function fromQuery(array $query): self {
    return new self(
      host: \is_string($query[self::HOST] ?? NULL) ? $query[self::HOST] : NULL,
      search: \is_string($query[self::SEARCH] ?? NULL) ? $query[self::SEARCH] : NULL,
      status: \is_string($query[self::STATUS] ?? NULL) ? $query[self::STATUS] : NULL,
      provider: \is_string($query[self::PROVIDER] ?? NULL) ? $query[self::PROVIDER] : NULL,
      revision: \is_string($query[self::REVISION] ?? NULL) ? $query[self::REVISION] : NULL,
      redirected: \is_string($query[self::REDIRECTED] ?? NULL) ? $query[self::REDIRECTED] : NULL,
    );
  }

  /**
   * Builds the URL query of the filter, without the keys the filter has no value for.
   *
   * @phpstan-return array<string, string>
   */
  public function query(): array {
    return \array_filter([
      self::HOST => $this->host,
      self::PROVIDER => $this->provider,
      self::SEARCH => $this->search,
      self::STATUS => $this->status instanceof FetchStatus ? $this->status->value : ($this->status === NULL ? NULL : (string) $this->status),
      self::REVISION => $this->revision?->value,
      self::REDIRECTED => match ($this->redirected) {
        TRUE => 'yes',
        FALSE => 'no',
        NULL => NULL,
      },
    ], static fn(?string $value): bool => $value !== NULL);
  }

  /**
   * Checks whether the filter selects every URL.
   */
  public function isEmpty(): bool {
    return $this->host === NULL && $this->provider === NULL && $this->search === NULL && $this->status === NULL && $this->revision === NULL && $this->redirected === NULL;
  }

}
