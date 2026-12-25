<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

/**
 * One redirect that a fetch followed.
 *
 * The redirect has the URL that the redirect led to. The status and the time are of the response that sent the
 * redirect. For example, `https://example.com/a` answers 301 with the location `https://example.com/b`. The redirect
 * has the URL `https://example.com/b` and the status 301.
 *
 * The status and the time are NULL when the fetch did not record them.
 *
 * @phpstan-type StoredRedirect array{url: string, status?: int<100, 599>, time?: int<0, max>}
 *
 * @internal
 */
final readonly class FetchRedirect {

  /**
   * @param string $url
   *   The URL that the redirect led to.
   * @param int<100, 599>|null $status
   *   The HTTP status code of the response that sent the redirect, such as 301 or 302, or NULL when not recorded.
   * @param \DateTimeImmutable|null $time
   *   When the fetch got the response that sent the redirect, or NULL when not recorded. The fetch tables store the
   *   time to the millisecond.
   */
  private function __construct(
    public string $url,
    public ?int $status,
    public ?\DateTimeImmutable $time,
  ) {
  }

  /**
   * @phpstan-param int<100, 599>|null $status
   */
  public static function of(string $url, ?int $status = NULL, ?\DateTimeImmutable $time = NULL): self {
    return new self(
      url: $url,
      status: $status,
      time: $time,
    );
  }

  /**
   * Reads a redirect from a value that toStored() built.
   *
   * A value that is text is the URL of a redirect without a status and a time. A status or a time that is not valid
   * is read as NULL.
   *
   * @return self|null
   *   The redirect, or NULL when the value has no URL.
   */
  public static function fromStored(mixed $stored): ?self {
    if (\is_string($stored)) {
      return self::of($stored);
    }
    if (!\is_array($stored) || !\is_string($stored['url'] ?? NULL)) {
      return NULL;
    }
    $status = $stored['status'] ?? NULL;
    $time = $stored['time'] ?? NULL;

    return new self(
      url: $stored['url'],
      status: \is_int($status) && $status >= 100 && $status <= 599 ? $status : NULL,
      time: \is_int($time) && $time >= 0 ? \DateTimeImmutable::createFromTimestamp($time / 1000) : NULL,
    );
  }

  /**
   * Builds the value that the fetch tables store in the JSON list of the redirects.
   *
   * The time is a Unix timestamp in milliseconds. The value has no `status` or `time` when the redirect has none. A
   * time before 1970 is not stored.
   *
   * @phpstan-return StoredRedirect
   */
  public function toStored(): array {
    $stored = ['url' => $this->url];
    if ($this->status !== NULL) {
      $stored['status'] = $this->status;
    }
    if ($this->time !== NULL) {
      // `U` is the seconds and `v` is the three digits of the milliseconds.
      $milliseconds = (int) $this->time->format('Uv');
      if ($milliseconds >= 0) {
        $stored['time'] = $milliseconds;
      }
    }

    return $stored;
  }

}
