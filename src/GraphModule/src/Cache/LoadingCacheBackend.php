<?php

declare(strict_types=1);

namespace Drupal\graph\Cache;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;

/**
 * Decorates a cache bin to skip writes while a graph load command runs.
 *
 * A graph load reads each entity once, so the load never reads again the
 * entries the load would write. The writes would push the entries the site
 * reads out of a shared backend, such as Redis. Reads always reach the bin.
 *
 * Deletes and invalidations always reach the bin. An entity saved during a
 * load is deleted from the bin, so web requests do not read a stale entity.
 *
 * @internal
 */
final class LoadingCacheBackend implements CacheBackendInterface, CacheTagsInvalidatorInterface {

  public function __construct(
    private readonly CacheBackendInterface $inner,
    private readonly GraphLoading $loading,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   * @phpstan-param bool $allow_invalid
   */
  public function get($cid, $allow_invalid = FALSE): object|false {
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
    return $this->inner->getMultiple($cids, $allow_invalid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   * @phpstan-param int $expire
   * @phpstan-param list<string> $tags
   */
  public function set($cid, $data, $expire = CacheBackendInterface::CACHE_PERMANENT, array $tags = []): void {
    if (!$this->loading->isEnabled()) {
      $this->inner->set($cid, $data, $expire, $tags);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, array<string, mixed>> $items
   */
  public function setMultiple(array $items): void {
    if (!$this->loading->isEnabled()) {
      $this->inner->setMultiple($items);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   */
  public function delete($cid): void {
    $this->inner->delete($cid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<string> $cids
   */
  public function deleteMultiple(array $cids): void {
    $this->inner->deleteMultiple($cids);
  }

  public function deleteAll(): void {
    $this->inner->deleteAll();
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param string $cid
   */
  public function invalidate($cid): void {
    $this->inner->invalidate($cid);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<string> $cids
   */
  public function invalidateMultiple(array $cids): void {
    $this->inner->invalidateMultiple($cids);
  }

  /**
   * Deletes every item in the decorated bin.
   *
   * Drupal 11 only: Drupal 12 removed the method from the interface, and deleteAll() replaces it.
   */
  public function invalidateAll(): void {
    $this->inner->deleteAll();
  }

  /**
   * Invalidates the tags in the decorated bin, when the decorated bin invalidates tags itself.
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
    $this->inner->removeBin();
  }

}
