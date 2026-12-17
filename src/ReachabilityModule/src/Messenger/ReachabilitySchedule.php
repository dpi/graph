<?php

declare(strict_types=1);

namespace Drupal\reachability\Messenger;

use Drupal\reachability\Messenger\DispatchFetches\DispatchFetches;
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
 * Sends a sync of the URLs (SyncUrls) once per sync interval, and dispatches the fetches (DispatchFetches).
 *
 * - Sends DispatchFetches every DISPATCH_INTERVAL seconds, unless fetching is disabled.
 * - Runs while a worker consumes the schedule transport, `scheduler_reachability`.
 * - Stateful (CheckpointState): a stopped worker sends one sync for the runs it missed, not one per run.
 * - Holds a lock, so with several workers only one sends the messages. The worker that holds the lock keeps it, and
 *   acquires it again on each run (LockBackendStore).
 * - The lock is a Symfony lock kept in the Drupal lock backend (LockBackendStore), released when the process shuts
 *   down, not when the lock object is destroyed: by then the database is closed.
 * - The intervals are read when a worker starts. A sync interval of 0 sends no sync, and a fetch interval of 0 sends
 *   no DispatchFetches.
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
    if ($this->settings->fetchInterval() > 0) {
      $schedule->add(RecurringMessage::every(
          frequency: self::DISPATCH_INTERVAL,
          message: new DispatchFetches(),
      ));
    }

    return $schedule;
  }

}
