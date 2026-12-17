<?php

declare(strict_types=1);

namespace Drupal\reachability\Schedule;

use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Stores the checkpoint of the reachability schedule: when the schedule last sent a message.
 *
 * A stateful schedule (Schedule::stateful()) reads the checkpoint when a worker starts, so a worker that was stopped
 * sends the sync it missed. The checkpoint is in the key-value store, not a cache bin, so a cache rebuild keeps the
 * checkpoint.
 *
 * @internal
 */
final readonly class CheckpointState implements CacheInterface {

  /**
   * The key-value collection of the checkpoint.
   */
  public const COLLECTION = 'reachability.schedule';

  public function __construct(
    private KeyValueFactoryInterface $keyValueFactory,
  ) {
  }

  /**
   * Gets a value, computed by $callback and stored when the store has no value, or when $beta is INF.
   *
   * The value computed is always stored: the schedule checkpoint never asks to skip storing.
   *
   * @phpstan-param array<mixed>|null $metadata
   */
  public function get(string $key, callable $callback, ?float $beta = NULL, ?array &$metadata = NULL): mixed {
    $store = $this->store();
    if ($beta !== \INF && $store->has($key)) {
      return $store->get($key);
    }

    $save = TRUE;
    $value = $callback(CheckpointItem::of($key), $save);
    $store->set($key, $value);

    return $value;
  }

  public function delete(string $key): bool {
    $this->store()->delete($key);
    return TRUE;
  }

  private function store(): KeyValueStoreInterface {
    return $this->keyValueFactory->get(self::COLLECTION);
  }

}
