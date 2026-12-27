<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger;

use Drupal\reachability\Messenger\DispatchFetches\DispatchFetches;
use Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrls;
use Drupal\reachability\Messenger\SyncUrls\SyncUrls;
use Drupal\reachability\Schedule\CheckpointState;
use Drupal\reachability\Settings\ReachabilitySettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * Runs regular tasks for Reachability.
 *
 * @internal
 */
#[AsSchedule(self::NAME)]
final readonly class ReachabilitySchedule implements ScheduleProviderInterface {

  /**
   * The schedule name. The schedule transport is `scheduler_` and the name.
   */
  public const NAME = 'reachability';

  /**
   * The lock name of the schedule.
   */
  public const LOCK = 'reachability.schedule';

  /**
   * How often the fetches are dispatched, in seconds.
   *
   * Missed runs are sent once (processOnlyLastMissedRun()), so a worker that starts after a stop sends one
   * DispatchFetches, not one per missed run.
   */
  public const DISPATCH_INTERVAL = 5;

  /**
   * How often the schedule checks for a requested sync, in seconds.
   */
  public const REQUEST_INTERVAL = 60;

  public function __construct(
    private ReachabilitySettings $settings,
    private CheckpointState $state,
    #[Autowire(service: 'reachability.lock_factory')]
    private LockFactory $locks,
  ) {
  }

  public function getSchedule(): Schedule {
    $schedule = (new Schedule())
      ->stateful($this->state)
      ->lock($this->locks->createLock(self::LOCK, autoRelease: FALSE))
      ->processOnlyLastMissedRun(TRUE);
    $interval = $this->settings->syncInterval();
    if ($interval > 0) {
      $schedule->add(RecurringMessage::every($interval, new SyncUrls()));
    }
    $schedule->add(RecurringMessage::every(
        frequency: self::REQUEST_INTERVAL,
        message: new SyncRequestedUrls(),
    ));
    if ($this->settings->fetchInterval() > 0) {
      $schedule->add(RecurringMessage::every(
          frequency: self::DISPATCH_INTERVAL,
          message: new DispatchFetches(),
      ));
    }

    return $schedule;
  }

}
