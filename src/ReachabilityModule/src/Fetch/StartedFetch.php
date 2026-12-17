<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * A fetch that started: the URL, read from the URL table, and what the fetch checks.
 *
 * @internal
 */
final readonly class StartedFetch {

  /**
   * The host is lower case and without `www.`.
   */
  private function __construct(
    public string $hash,
    public string $url,
    public string $host,
    public FetchKind $kind,
  ) {
  }

  /**
   * Creates the started fetch from a row of the URL table.
   *
   * @param array<string, mixed> $row
   *   The row, with `url_hash`, `url` and `host` of the URL table.
   * @param \Drupal\reachability\Fetch\FetchKind $kind
   *   What the fetch checks.
   *
   * @throws \UnexpectedValueException
   *   When the row is missing a column, or a column is empty.
   */
  public static function fromRow(array $row, FetchKind $kind): self {
    $column = static function (string $name) use ($row): string {
      $value = $row[$name] ?? NULL;
      return \is_string($value) && $value !== '' ? $value : throw new \UnexpectedValueException(\sprintf('The URL row has no %s.', $name));
    };

    return new self(
      hash: $column('url_hash'),
      url: $column('url'),
      host: $column('host'),
      kind: $kind,
    );
  }

}
