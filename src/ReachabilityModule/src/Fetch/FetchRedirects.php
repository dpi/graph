<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * The redirects that a fetch followed, in order.
 *
 * Each redirect has the URL that the redirect led to, and the status and the time of the response that sent the
 * redirect (FetchRedirect). The URL of the last redirect is the final URL, the URL of the last response. A fetch that
 * followed no redirect has no redirects. The fetch tables store the redirects as a JSON list, or NULL when there is
 * no redirect.
 *
 * @implements \IteratorAggregate<int, \Drupal\reachability\Fetch\FetchRedirect>
 *
 * @internal
 */
final readonly class FetchRedirects implements \Countable, \IteratorAggregate {

  /**
   * @phpstan-param list<\Drupal\reachability\Fetch\FetchRedirect> $redirects
   */
  private function __construct(
    private array $redirects,
  ) {
  }

  /**
   * Creates the redirects, in the order that the fetch followed the redirects.
   *
   * @phpstan-param iterable<\Drupal\reachability\Fetch\FetchRedirect> $redirects
   */
  public static function of(iterable $redirects): self {
    return new self(redirects: \iterator_to_array($redirects, FALSE));
  }

  /**
   * Creates the redirects of a fetch that followed no redirect.
   */
  public static function none(): self {
    return new self(redirects: []);
  }

  /**
   * Reads the redirects from a value that toStored() wrote.
   *
   * A value that is not a JSON list gives no redirects. An entry of the list without a URL is skipped. An entry that
   * is text is the URL of a redirect without a status and a time.
   */
  public static function fromStored(?string $stored): self {
    try {
      $entries = \json_decode($stored ?? '', TRUE, flags: \JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      return self::none();
    }
    if (!\is_array($entries) || !\array_is_list($entries)) {
      return self::none();
    }

    return $entries
      |> (static fn(array $entries): array => \array_map(FetchRedirect::fromStored(...), $entries))
      |> \array_filter(...)
      |> self::of(...);
  }

  /**
   * Builds the value that the fetch tables store.
   *
   * The value is a JSON list with an object of each redirect (FetchRedirect::toStored()), or NULL when there is no
   * redirect.
   */
  public function toStored(): ?string {
    if ($this->redirects === []) {
      return NULL;
    }

    return \json_encode(
      \array_map(static fn(FetchRedirect $redirect): array => $redirect->toStored(), $this->redirects),
      \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
    );
  }

  /**
   * Gets the URL of the last response, or NULL when the fetch followed no redirect.
   */
  public function finalUrl(): ?string {
    return $this->last()?->url;
  }

  /**
   * Gets the redirect that led to the final URL, or NULL when the fetch followed no redirect.
   */
  public function last(): ?FetchRedirect {
    return \array_last($this->redirects);
  }

  public function isEmpty(): bool {
    return $this->redirects === [];
  }

  /**
   * @phpstan-return int<0, max>
   */
  public function count(): int {
    return \count($this->redirects);
  }

  /**
   * @phpstan-return \ArrayIterator<int, \Drupal\reachability\Fetch\FetchRedirect>
   */
  public function getIterator(): \ArrayIterator {
    return new \ArrayIterator($this->redirects);
  }

}
