<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * The URLs that a fetch was redirected to, in order.
 *
 * The last URL is the final URL, the URL of the last response. A fetch that followed no redirect has no URL. The
 * fetch tables store the URLs as a JSON list, or NULL when there is no URL.
 *
 * @implements \IteratorAggregate<int, string>
 *
 * @internal
 */
final readonly class FetchRedirects implements \Countable, \IteratorAggregate {

  /**
   * @phpstan-param list<string> $urls
   */
  private function __construct(
    private array $urls,
  ) {
  }

  /**
   * Creates the redirects from the URLs, in the order that the fetch followed the redirects.
   *
   * @phpstan-param iterable<string> $urls
   */
  public static function of(iterable $urls): self {
    return new self(urls: \iterator_to_array($urls, FALSE));
  }

  /**
   * Creates the redirects of a fetch that followed no redirect.
   */
  public static function none(): self {
    return new self(urls: []);
  }

  /**
   * Reads the redirects from a value that toStored() wrote.
   *
   * A value that is not a JSON list gives no redirects. An entry of the list that is not text is skipped.
   */
  public static function fromStored(?string $stored): self {
    try {
      $urls = \json_decode($stored ?? '', TRUE, flags: \JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return self::none();
    }

    return \is_array($urls) && \array_is_list($urls) ? \array_filter($urls, \is_string(...)) |> self::of(...) : self::none();
  }

  /**
   * Builds the value that the fetch tables store.
   *
   * The value is a JSON list of the URLs, or NULL when there is no URL.
   */
  public function toStored(): ?string {
    return $this->urls === [] ? NULL : \json_encode($this->urls, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
  }

  /**
   * Gets the URL of the last response, or NULL when the fetch followed no redirect.
   */
  public function finalUrl(): ?string {
    return \array_last($this->urls);
  }

  public function isEmpty(): bool {
    return $this->urls === [];
  }

  /**
   * @phpstan-return int<0, max>
   */
  public function count(): int {
    return \count($this->urls);
  }

  /**
   * @phpstan-return \ArrayIterator<int, string>
   */
  public function getIterator(): \ArrayIterator {
    return new \ArrayIterator($this->urls);
  }

}
