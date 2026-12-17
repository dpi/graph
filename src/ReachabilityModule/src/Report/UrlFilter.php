<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

/**
 * Filters the URLs of a report by host, text the URL contains, and the status of the last fetch.
 *
 * @internal
 */
final readonly class UrlFilter {

  /**
   * The URL query key of the host.
   */
  public const HOST = 'host';

  /**
   * The URL query key of the search.
   */
  public const SEARCH = 'search';

  /**
   * The URL query key of the status.
   */
  public const STATUS = 'status';

  /**
   * The host, lower case and without `www.`, or NULL for every host.
   */
  public ?string $host;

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

  public function __construct(
    ?string $host = NULL,
    ?string $search = NULL,
    ?string $status = NULL,
  ) {
    $host = \strtolower(\trim($host ?? ''));
    $host = \str_starts_with($host, 'www.') ? \substr($host, 4) : $host;
    $search = \trim($search ?? '');
    $this->host = $host === '' ? NULL : $host;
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
      self::SEARCH => $this->search,
      self::STATUS => $this->status instanceof FetchStatus ? $this->status->value : ($this->status === NULL ? NULL : (string) $this->status),
    ], static fn(?string $value): bool => $value !== NULL);
  }

  /**
   * Checks whether the filter selects every URL.
   */
  public function isEmpty(): bool {
    return $this->host === NULL && $this->search === NULL && $this->status === NULL;
  }

}
