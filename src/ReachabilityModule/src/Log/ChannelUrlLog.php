<?php

declare(strict_types=1);

namespace Drupal\reachability\Log;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;

/**
 * A URL log that writes the records of URLs to a log channel.
 *
 * @internal
 */
final readonly class ChannelUrlLog implements LoggerInterface {

  use LoggerTrait;

  /**
   * The PSR-3 levels, ordered.
   */
  private const LEVELS = [
    LogLevel::EMERGENCY,
    LogLevel::ALERT,
    LogLevel::CRITICAL,
    LogLevel::ERROR,
    LogLevel::WARNING,
    LogLevel::NOTICE,
    LogLevel::INFO,
    LogLevel::DEBUG,
  ];

  /**
   * The minimum level is the least severe level.
   */
  public function __construct(
    private LoggerInterface $logger,
    private string $minimumLevel = LogLevel::INFO,
  ) {
  }

  public function log($level, string|\Stringable $message, array $context = []): void {
    $severity = \array_search($level, self::LEVELS, TRUE);
    if ($severity === FALSE || $severity > \array_search($this->minimumLevel, self::LEVELS, TRUE)) {
      return;
    }
    $url = $context['url'] ?? NULL;
    if (\is_string($url)) {
      $message = '@url: ' . $message;
      $context['@url'] = $url;
    }
    $this->logger->log($level, $message, $context);
  }

}
