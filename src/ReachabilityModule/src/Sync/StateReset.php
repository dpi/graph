<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

use Drupal\Core\Database\Connection;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Schedule\CheckpointState;
use Drupal\reachability\Url\TrackedUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Clears the fetches, the fetch state and the schedule checkpoint, and optionally the URL table.
 *
 * - The fetches, the fetch state of each URL and the state of each host are
 *   emptied, and the schedule checkpoint is removed.
 * - Without the URLs, each use of each URL is given a fetch state due now, so
 *   the fetches start again at the next dispatch.
 * - With the URLs, the URL table, the origins and the time of the last sync
 *   are emptied too, and the next sync adds the URLs again.
 * - The reset holds the sync lock, so it does not run during a sync. A fetch
 *   message sent before the reset is skipped, as its claim is gone.
 *
 * @internal
 */
final readonly class StateReset {

  public function __construct(
    private Connection $database,
    private Fetches $fetches,
    private StateInterface $state,
    private KeyValueFactoryInterface $keyValueFactory,
    #[Autowire(service: 'reachability.lock_factory')]
    private LockFactory $locks,
  ) {
  }

  /**
   * Clears the state of the fetches, and optionally the URLs.
   *
   * @param bool $urls
   *   Whether to also empty the URL table, the origins and the time of the last sync.
   *
   * @return int<0, max>|null
   *   The number of fetches due now, a URL with both uses counting twice, or NULL when a sync is running.
   */
  public function reset(bool $urls): ?int {
    $lock = $this->locks->createLock(UrlSync::LOCK, autoRelease: FALSE);
    if (!$lock->acquire()) {
      return NULL;
    }

    try {
      foreach ([Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE] as $table) {
        $this->database->truncate($table)->execute();
      }
      $this->keyValueFactory->get(CheckpointState::COLLECTION)->deleteAll();
      if (!$urls) {
        return $this->fetches->syncStates()[0];
      }

      foreach ([TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE] as $table) {
        $this->database->truncate($table)->execute();
      }
      $this->state->delete(SyncState::LAST_SYNC);
      return 0;
    }
    finally {
      $lock->release();
    }
  }

}
