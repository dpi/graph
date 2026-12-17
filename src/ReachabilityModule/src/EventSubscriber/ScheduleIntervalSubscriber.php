<?php

declare(strict_types=1);

namespace Drupal\reachability\EventSubscriber;

use Drupal\Core\Cache\CacheFactoryInterface;
use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stops the Messenger workers when the sync or fetch interval changes, so the restarted workers use the new interval.
 *
 * - A worker reads the schedule (ReachabilitySchedule) only when it starts.
 * - Each worker stops once its item is gone from the restart signal pool of sm
 *   (cache.messenger.restart_workers_signal).
 * - That pool cannot clear itself, so its cache bin, `sm`, is emptied instead, as a cache rebuild does.
 * - A process manager, such as Supervisor, starts the workers again.
 *
 * @internal
 */
final readonly class ScheduleIntervalSubscriber implements EventSubscriberInterface {

  /**
   * The cache bin under the restart signal pool that sm defines.
   */
  private const SIGNAL_BIN = 'sm';

  public function __construct(
    #[Autowire(service: 'cache.messenger.restart_workers_signal')]
    private CacheItemPoolInterface $restartSignal,
    private CacheFactoryInterface $cacheFactory,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::SAVE => 'onSave'];
  }

  public function onSave(ConfigCrudEvent $event): void {
    if ($event->getConfig()->getName() !== 'reachability.settings' || !($event->isChanged('sync-interval') || $event->isChanged('fetch-interval'))) {
      return;
    }

    try {
      $this->restartSignal->clear();
    }
    catch (\LogicException) {
      $this->cacheFactory->get(self::SIGNAL_BIN)->deleteAll();
    }
    $this->logger->info('The sync or fetch interval changed, so the Messenger workers were told to stop. Start the workers again to use the new interval.');
  }

}
