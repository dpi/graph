<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger\DispatchFetches;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\reachability\Fetch\Fetcher\FetchRequest;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Messenger\FetchMedia\FetchMedia;
use Drupal\reachability\Messenger\FetchUrl\FetchUrl;
use Drupal\reachability\Settings\ReachabilitySettings;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Claims the fetches due whose host is free, sends a message of each, and removes the fetches past the maximum age.
 *
 * - One fetch of each free host, the fetch due first, so a host is never
 *   fetched twice at once. Links and media share the host: a fetch of the
 *   page of a link is a FetchUrl message, and a fetch of the oEmbed response
 *   of remote media is a FetchMedia message.
 * - At most the fetch concurrency of claims at once, counting the claims of
 *   earlier dispatches still running. So after the workers stopped, however
 *   long, the fetches start a few at a time, not all at once.
 * - A claimed host is busy until the claim runs out and a fetch would have
 *   timed out, or until the fetch frees the host.
 * - The fetches are sent now, never delayed: only the fetch state table says
 *   when a URL is due.
 *
 * @see \Drupal\reachability\Messenger\DispatchFetches\DispatchFetches
 *
 * @internal
 */
#[AsMessageHandler]
final readonly class DispatchFetchesHandler {

  /**
   * The most hosts read by one dispatch.
   */
  private const HOSTS = 1000;

  public function __construct(
    private Fetches $fetches,
    private FetchHosts $hosts,
    private ReachabilitySettings $settings,
    private TimeInterface $time,
    private MessageBusInterface $bus,
    #[Autowire(service: 'logger.channel.reachability.fetch')]
    private LoggerInterface $logger,
  ) {
  }

  public function __invoke(DispatchFetches $message): void {
    $interval = $this->settings->fetchInterval();
    if ($interval === 0) {
      return;
    }

    $now = \DateTimeImmutable::createFromTimestamp($this->time->getCurrentTime());
    $slots = $this->settings->fetchConcurrency() - $this->fetches->claimedCount($now);
    $busyFor = Fetches::CLAIM_TTL + FetchRequest::TIMEOUT + $this->settings->hostInterval();
    $dispatched = 0;
    foreach ($slots > 0 ? $this->hosts->due($now, $interval, self::HOSTS) : [] as $host) {
      $claim = $this->fetches->claim($host, $now, $interval);
      if ($claim === NULL) {
        $this->hosts->setFirstStarted($host, $this->fetches->firstStarted($host), $now);
        continue;
      }
      $this->hosts->freeAt($host, $now->add(new \DateInterval('PT' . $busyFor . 'S')));
      $this->bus->dispatch(match ($claim->kind) {
        FetchKind::Link => new FetchUrl(
          hash: $claim->hash,
          claimed: $now,
        ),
        FetchKind::Media => new FetchMedia(
          hash: $claim->hash,
          claimed: $now,
        ),
      });
      if (++$dispatched >= $slots) {
        break;
      }
    }

    $maxAge = $this->settings->fetchMaxAge();
    $removed = $maxAge === 0 ? 0 : $this->fetches->removeBefore($now->sub(new \DateInterval('PT' . $maxAge . 'S')));

    if ($dispatched > 0 || $removed > 0) {
      $this->logger->info('Sent @dispatched fetches, and removed @removed fetches older than the maximum age.', [
        '@dispatched' => $dispatched,
        '@removed' => $removed,
      ]);
    }
  }

}
