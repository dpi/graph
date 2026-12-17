<?php

declare(strict_types=1);

namespace Drupal\reachability\Lock;

use Drupal\Core\Lock\LockBackendInterface;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;

/**
 * Stores Symfony locks in the Drupal lock backend, and lets the process that holds a lock acquire it again.
 *
 * - The module's locks are Symfony locks from the `reachability.lock_factory`
 *   service, backed by this store and the Drupal `lock` service. The Drupal
 *   lock name is the lock's resource name.
 * - The scheduler acquires its lock on each run of the schedule, including in
 *   the worker that already holds it. The Drupal lock backend extends a lock
 *   the process holds, so the worker keeps sending the messages of the
 *   schedule. The deduplicating store of `sm` refuses a lock that is held by
 *   anyone, so a worker would send one run, then nothing until the lock
 *   expires.
 * - The Drupal lock backend releases the locks of a process when the process
 *   shuts down.
 *
 * @internal
 */
final readonly class LockBackendStore implements PersistingStoreInterface {

  /**
   * How long a lock is held before the scheduler sets its time to live, in seconds.
   */
  private const TTL = 30.0;

  public function __construct(
    private LockBackendInterface $lock,
  ) {
  }

  public function save(Key $key): void {
    $this->acquire($key, self::TTL);
  }

  public function delete(Key $key): void {
    $key->removeState(self::class);
    $this->lock->release(self::name($key));
  }

  public function exists(Key $key): bool {
    return $key->hasState(self::class) && !$this->lock->lockMayBeAvailable(self::name($key));
  }

  public function putOffExpiration(Key $key, float $ttl): void {
    $this->acquire($key, $ttl);
  }

  /**
   * Acquires the lock of a key for $ttl seconds, or extends the lock the process holds.
   *
   * @throws \Symfony\Component\Lock\Exception\LockConflictedException
   *   When another process holds the lock.
   */
  private function acquire(Key $key, float $ttl): void {
    if (!$this->lock->acquire(self::name($key), $ttl)) {
      $key->removeState(self::class);
      throw new LockConflictedException(\sprintf('Another process holds the lock %s.', $key));
    }
    $key->setState(self::class, TRUE);
  }

  /**
   * Gets the Drupal lock name of a key.
   */
  private static function name(Key $key): string {
    return (string) $key;
  }

}
