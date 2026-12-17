<?php

declare(strict_types=1);

namespace Drupal\reachability\Log;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * Sends each record to several loggers.
 *
 * @internal
 */
final readonly class CompositeLogger implements LoggerInterface {

  use LoggerTrait;

  /**
   * @phpstan-param iterable<\Psr\Log\LoggerInterface> $loggers
   */
  public function __construct(
    private iterable $loggers,
  ) {
  }

  public function log($level, string|\Stringable $message, array $context = []): void {
    foreach ($this->loggers as $logger) {
      $logger->log($level, $message, $context);
    }
  }

}
