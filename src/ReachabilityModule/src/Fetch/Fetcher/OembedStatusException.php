<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch\Fetcher;

/**
 * An oEmbed endpoint answered with a status other than 2xx.
 *
 * Extends \Exception, as Embera expects of an HTTP client.
 *
 * @internal
 */
final class OembedStatusException extends \Exception {

  /**
   * @phpstan-param int<0, 599> $status
   */
  private function __construct(
    public readonly int $status,
  ) {
    parent::__construct(\sprintf('The oEmbed endpoint answered HTTP %d.', $status));
  }

  /**
   * Creates the exception of a status.
   *
   * @phpstan-param int<0, 599> $status
   */
  public static function of(int $status): self {
    return new self(status: $status);
  }

}
