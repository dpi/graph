<?php

declare(strict_types=1);

namespace Drupal\reachability\Log;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * Logs what happens to one URL: a log channel per URL.
 *
 * Each record gets the URL (`url`) and the hash of the URL (`url_hash`) in its context, and goes to the URL logs
 * (UrlLoggers::BACKEND), which each log the record their own way.
 *
 * @internal
 */
final readonly class UrlLogger implements LoggerInterface {

  use LoggerTrait;

  private function __construct(
    public string $hash,
    public string $url,
    private LoggerInterface $backend,
  ) {
  }

  /**
   * Creates the logger of a URL, which logs to $backend, the URL logs.
   */
  public static function of(string $hash, string $url, LoggerInterface $backend): self {
    return new self(
      hash: $hash,
      url: $url,
      backend: $backend,
    );
  }

  public function log($level, string|\Stringable $message, array $context = []): void {
    $this->backend->log($level, $message, [
      'url' => $this->url,
      'url_hash' => $this->hash,
    ] + $context);
  }

}
