<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\State\StateInterface;

/**
 * Records when the URLs were last synced.
 *
 * @internal
 */
final readonly class SyncState {

  /**
   * The state key of the time of the last sync, as a Unix timestamp.
   */
  public const LAST_SYNC = 'reachability.last_sync';

  public function __construct(
    private StateInterface $state,
    private TimeInterface $time,
  ) {
  }

  /**
   * Gets the time of the last sync, as a Unix timestamp, or NULL when the URLs were never synced.
   */
  public function lastSync(): ?int {
    $time = $this->state->get(self::LAST_SYNC);

    return \is_int($time) ? $time : NULL;
  }

  /**
   * Records a sync at the current time.
   */
  public function synced(): void {
    $this->state->set(self::LAST_SYNC, $this->time->getCurrentTime());
  }

}
