<?php

declare(strict_types=1);

namespace Drupal\reachability\Log;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gets the logger of a URL (UrlLogger).
 *
 * The records of every URL go to the URL logs: the services tagged TAG, joined by the BACKEND service
 * (CompositeLogger). For now the only URL log is the fetch log channel, `reachability.fetch` (ChannelUrlLog).
 *
 * @internal
 */
final readonly class UrlLoggers {

  /**
   * The service of the URL logs together.
   */
  public const BACKEND = 'reachability.url_log';

  /**
   * The tag of a URL log: a PSR-3 logger that gets the records of every URL.
   */
  public const TAG = 'reachability.url_log';

  public function __construct(
    #[Autowire(service: self::BACKEND)]
    private LoggerInterface $backend,
  ) {
  }

  /**
   * Gets the logger of a URL.
   */
  public function get(string $hash, string $url): UrlLogger {
    return UrlLogger::of($hash, $url, $this->backend);
  }

}
