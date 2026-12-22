<?php

declare(strict_types=1);

namespace Drupal\reachability\Fetch;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\reachability\Log\UrlLoggers;
use Drupal\reachability\Settings\ReachabilitySettings;

/**
 * Runs a claimed fetch of either kind: starts the fetch, records the result, frees the host, and logs the outcome.
 *
 * - Starts only with the claim of the message (Fetches::start()), which
 *   records the start, so the next fetch of the kind is due one fetch
 *   interval on. A duplicate, a retry or a late message is skipped, and the
 *   URL waits the fetch interval even when the fetch fails or throws.
 * - Frees the host one host interval after the start of the fetch, or after
 *   the end when the fetch failed or the host answered 429
 *   (FetchResult::holdsHost()).
 * - A fetch that throws is recorded as a fetch without a response, and the
 *   exception is thrown again.
 * - Logs the outcome to the logger of the URL (UrlLoggers): a response at
 *   debug, no response or 429 at warning, and a fetch that throws at error.
 *   The message of a redirected response has the number of redirects and
 *   the final URL. A media fetch's messages start with `oEmbed: `.
 *
 * @internal
 */
final readonly class FetchRunner {

  public function __construct(
    private Fetches $fetches,
    private FetchHosts $hosts,
    private ReachabilitySettings $settings,
    private TimeInterface $time,
    private UrlLoggers $loggers,
  ) {
  }

  /**
   * Runs a claimed fetch.
   *
   * $claimed is the claim of the fetch message. $fetch fetches the URL, given the URL.
   *
   * @phpstan-param \Closure(string): \Drupal\reachability\Fetch\FetchResult $fetch
   *
   * @throws \Throwable
   *   What the fetch throws, after the fetch is recorded.
   */
  public function run(string $hash, FetchKind $kind, \DateTimeImmutable $claimed, \Closure $fetch): void {
    if ($this->settings->fetchInterval() === 0) {
      return;
    }
    $started = $this->now();
    $startedFetch = $this->fetches->start($hash, $kind, $claimed, $started);
    if ($startedFetch === NULL) {
      return;
    }
    $logger = $this->loggers->get($startedFetch->hash, $startedFetch->url);
    $prefix = $kind->logPrefix();

    $hostInterval = new \DateInterval('PT' . $this->settings->hostInterval() . 'S');
    try {
      $result = $fetch($startedFetch->url);
    }
    catch (\Throwable $e) {
      $ended = $this->now();
      $this->hosts->freeAt($startedFetch->host, $ended->add($hostInterval));
      $this->fetches->record($startedFetch->hash, $kind, FetchResult::threw($e), $ended, $this->settings->fetchKeep());
      $logger->error($prefix . 'The fetch threw @class: @message', ['@class' => $e::class, '@message' => $e->getMessage(), 'exception' => $e]);
      throw $e;
    }
    $ended = $this->now();
    $free = ($result->holdsHost() ? $ended : $started)->add($hostInterval);
    $this->hosts->freeAt($startedFetch->host, $free);
    $this->fetches->record($startedFetch->hash, $kind, $result, $ended, $this->settings->fetchKeep());
    match (TRUE) {
      $result->error !== NULL => $logger->warning($prefix . 'No response, so the host waits until @free: @error', ['@error' => $result->detail === NULL ? $result->error : $result->error . ' ' . $result->detail, '@free' => $free->format(\DATE_ATOM)]),
      $result->holdsHost() => $logger->warning($prefix . 'HTTP @status: the host asks to slow down, and waits until @free.', ['@status' => $result->status, '@free' => $free->format(\DATE_ATOM)]),
      $result->redirects->isEmpty() => $logger->debug($prefix . 'HTTP @status.', ['@status' => $result->status]),
      default => $logger->debug($prefix . (\count($result->redirects) === 1 ? 'HTTP @status after 1 redirect: @final' : 'HTTP @status after @count redirects: @final'), ['@status' => $result->status, '@count' => \count($result->redirects), '@final' => $result->redirects->finalUrl()]),
    };
  }

  private function now(): \DateTimeImmutable {
    return \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime());
  }

}
