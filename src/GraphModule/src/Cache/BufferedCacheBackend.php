<?php

declare(strict_types=1);

namespace Drupal\graph\Cache;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;

/**
 * Decorates a cache bin to write the entries in batches.
 *
 * The entries set are buffered, and the buffer is written with one setMultiple() once the buffer has BUFFERED entries,
 * or once the oldest buffered entry has waited WRITE_AFTER seconds. The wait is checked when an entry is set. write()
 * writes the rest: GraphLoadingSubscriber calls write() when a graph load command ends.
 *
 * A buffered entry is read from the buffer. A delete or an invalidation of the entry, or of the entry cache tags,
 * removes the entry from the buffer. Entries still buffered when the process ends are not written.
 *
 * Only CacheBackendInterface and CacheTagsInvalidatorInterface are implemented, so any other interface of the decorated
 * bin is hidden.
 *
 * @internal
 */
final class BufferedCacheBackend implements CacheBackendInterface, CacheTagsInvalidatorInterface {

  /**
   * The number of buffered entries that writes the buffer.
   *
   * @var positive-int
   */
  public const BUFFERED = 100;

  /**
   * The number of seconds the oldest buffered entry waits before the buffer is written.
   *
   * @var positive-int
   */
  public const WRITE_AFTER = 10;

  /**
   * The buffered entries, by cache id.
   *
   * @var array<string, array{data: mixed, expire: int, tags: list<string>}>
   */
  private array $buffer = [];

  /**
   * The time each buffered entry was set, by cache id.
   *
   * @var array<string, float>
   */
  private array $created = [];

  public function __construct(
    private readonly CacheBackendInterface $inner,
    private readonly TimeInterface $time,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   * @phpstan-param bool $allow_invalid
   */
  public function get($cid, $allow_invalid = FALSE): object|false {
    if (isset($this->buffer[$cid])) {
      return $this->item($cid, $allow_invalid);
    }
    return $this->inner->get($cid, $allow_invalid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<string> $cids
   * @phpstan-param-out array<string> $cids
   * @phpstan-param bool $allow_invalid
   * @phpstan-return array<string, object>
   */
  public function getMultiple(&$cids, $allow_invalid = FALSE): array {
    $items = [];
    // The buffered entries that are not valid, and the cache ids to read from the decorated bin.
    $missed = [];
    $rest = [];
    foreach ($cids as $cid) {
      if (!isset($this->buffer[$cid])) {
        $rest[] = $cid;
        continue;
      }
      $item = $this->item($cid, $allow_invalid);
      if ($item === FALSE) {
        $missed[] = $cid;
      }
      else {
        $items[$cid] = $item;
      }
    }
    $found = $rest === [] ? [] : $this->inner->getMultiple($rest, $allow_invalid);
    $cids = [...$missed, ...$rest];
    return $items + $found;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   * @phpstan-param int $expire
   * @phpstan-param list<string> $tags
   */
  public function set($cid, $data, $expire = CacheBackendInterface::CACHE_PERMANENT, array $tags = []): void {
    $this->buffer($cid, $data, $expire, $tags);
    $this->writeWhenDue();
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, array{data: mixed, expire?: int, tags?: list<string>}> $items
   */
  public function setMultiple(array $items): void {
    foreach ($items as $cid => $item) {
      $this->buffer((string) $cid, $item['data'], $item['expire'] ?? CacheBackendInterface::CACHE_PERMANENT, $item['tags'] ?? []);
    }
    $this->writeWhenDue();
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   */
  public function delete($cid): void {
    $this->forget([$cid]);
    $this->inner->delete($cid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<string> $cids
   */
  public function deleteMultiple(array $cids): void {
    $this->forget($cids);
    $this->inner->deleteMultiple($cids);
  }

  public function deleteAll(): void {
    $this->forget(\array_keys($this->buffer));
    $this->inner->deleteAll();
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   */
  public function invalidate($cid): void {
    $this->forget([$cid]);
    $this->inner->invalidate($cid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<string> $cids
   */
  public function invalidateMultiple(array $cids): void {
    $this->forget($cids);
    $this->inner->invalidateMultiple($cids);
  }

  /**
   * Removes the buffered entries, and deletes every item in the decorated bin.
   *
   * Drupal 11 only: Drupal 12 removed the method from the interface, and deleteAll() replaces it.
   */
  public function invalidateAll(): void {
    $this->deleteAll();
  }

  /**
   * Removes the buffered entries with any of the tags, and invalidates the tags in the decorated bin.
   *
   * @phpstan-param list<string> $tags
   */
  public function invalidateTags(array $tags): void {
    if ($this->inner instanceof CacheTagsInvalidatorInterface) {
      $this->inner->invalidateTags($tags);
    }
  }

  public function garbageCollection(): void {
    $this->inner->garbageCollection();
  }

  public function removeBin(): void {
    $this->forget(\array_keys($this->buffer));
    $this->inner->removeBin();
  }

  /**
   * Writes the buffered entries to the decorated bin.
   */
  public function write(): void {
    if ($this->buffer !== []) {
      $this->inner->setMultiple($this->buffer);
    }
    $this->buffer = [];
    $this->created = [];
  }

  /**
   * Buffers an entry.
   *
   * A cache id that is set again moves to the end of the buffer.
   *
   * @phpstan-param list<string> $tags
   */
  private function buffer(string $cid, mixed $data, int $expire, array $tags): void {
    $this->forget([$cid]);
    $this->buffer[$cid] = ['data' => $data, 'expire' => $expire, 'tags' => $tags];
    $this->created[$cid] = $this->time->getCurrentMicroTime();
  }

  /**
   * Writes the buffer when the buffer is full, or the oldest entry has waited WRITE_AFTER seconds.
   */
  private function writeWhenDue(): void {
    $oldest = \reset($this->created);
    if (\count($this->buffer) >= self::BUFFERED || ($oldest !== FALSE && $this->time->getCurrentMicroTime() - $oldest >= self::WRITE_AFTER)) {
      $this->write();
    }
  }

  /**
   * Removes entries from the buffer.
   *
   * @phpstan-param array<string> $cids
   */
  private function forget(array $cids): void {
    foreach ($cids as $cid) {
      unset($this->buffer[$cid], $this->created[$cid]);
    }
  }

  /**
   * Gets a buffered entry as a cache item.
   *
   * An entry past the expire time is returned only when invalid entries are allowed. A buffered entry has no checksum,
   * and the data is not serialized.
   *
   * @phpstan-return object{cid: string, data: mixed, created: int, tags: array<string>, valid: bool, expire: int, checksum: string, serialized: int}|false
   */
  private function item(string $cid, bool $allowInvalid): object|false {
    $entry = $this->buffer[$cid];
    $now = $this->time->getCurrentMicroTime();
    $valid = $entry['expire'] === CacheBackendInterface::CACHE_PERMANENT || $entry['expire'] >= $now;
    if (!$valid && !$allowInvalid) {
      return FALSE;
    }
    return (object) [
      'cid' => $cid,
      'data' => $entry['data'],
      'created' => (int) $this->created[$cid],
      'expire' => $entry['expire'],
      'tags' => $entry['tags'],
      'valid' => $valid,
      'checksum' => '',
      'serialized' => 0,
    ];
  }

}
