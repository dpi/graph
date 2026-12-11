<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\MemoryBackend;
use Drupal\graph\Cache\BufferedCacheBackend;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the cache bin decorator that writes the entries in batches.
 *
 * The buffer is written once the buffer has BUFFERED entries, once the oldest entry has waited WRITE_AFTER seconds, or
 * by write(). A buffered entry is read from the buffer, and a delete or an invalidation removes the entry from the
 * buffer.
 */
#[CoversClass(BufferedCacheBackend::class)]
#[Group('graph')]
final class BufferedCacheBackendTest extends UnitTestCase {

  /**
   * The current time of the bins, in seconds, set by the test.
   */
  private float $now = 1000.0;

  /**
   * The decorated bin.
   */
  private MemoryBackend $inner;

  private BufferedCacheBackend $bin;

  protected function setUp(): void {
    parent::setUp();
    $time = $this->createStub(TimeInterface::class);
    $time->method('getCurrentMicroTime')->willReturnCallback(fn (): float => $this->now);
    $time->method('getRequestMicroTime')->willReturnCallback(fn (): float => $this->now);
    $time->method('getCurrentTime')->willReturnCallback(fn (): int => (int) $this->now);
    $time->method('getRequestTime')->willReturnCallback(fn (): int => (int) $this->now);
    $this->inner = new MemoryBackend($time);
    $this->bin = new BufferedCacheBackend($this->inner, $time);
  }

  /**
   * Tests that the buffer is written once the buffer has BUFFERED entries.
   */
  public function testBuffered(): void {
    foreach (\range(1, BufferedCacheBackend::BUFFERED - 1) as $i) {
      $this->bin->set("cid:{$i}", "data {$i}");
    }
    self::assertNull($this->written('cid:1'));
    self::assertSame('data 1', $this->bin->get('cid:1')->data ?? NULL);

    $this->bin->set('cid:last', 'last');
    self::assertSame('data 1', $this->written('cid:1'));
    self::assertSame('last', $this->written('cid:last'));
  }

  /**
   * Tests that the buffer is written once the oldest entry has waited WRITE_AFTER seconds, checked when an entry is set.
   */
  public function testWait(): void {
    $this->bin->set('first', 'first');
    $this->now += BufferedCacheBackend::WRITE_AFTER - 1;
    $this->bin->set('second', 'second');
    self::assertNull($this->written('first'));

    $this->now += 1;
    $this->bin->set('third', 'third');
    self::assertSame('first', $this->written('first'));
    self::assertSame('third', $this->written('third'));
  }

  /**
   * Tests that write() writes the entries with their expire time and tags, and empties the buffer.
   */
  public function testWrite(): void {
    $this->bin->setMultiple([
      'a' => ['data' => 'A', 'tags' => ['node:1']],
      'b' => ['data' => 'B', 'expire' => 2000],
    ]);
    $this->bin->write();

    $a = $this->inner->get('a');
    self::assertIsObject($a);
    self::assertSame(['node:1'], $a->tags);
    $b = $this->inner->get('b');
    self::assertIsObject($b);
    self::assertSame(2000, $b->expire);

    // The buffer is empty: a write of the decorated bin is read through.
    $this->inner->set('a', 'newer');
    self::assertSame('newer', $this->bin->get('a')->data ?? NULL);
  }

  /**
   * Tests that getMultiple() reads the buffer, then the decorated bin, and leaves the cache ids not found.
   */
  public function testGetMultiple(): void {
    $this->inner->set('stored', 'stored');
    $this->bin->set('buffered', 'buffered');
    $this->bin->set('expired', 'expired', 900);

    $cids = ['stored', 'buffered', 'expired', 'missing'];
    $items = $this->bin->getMultiple($cids);

    self::assertSame(['buffered' => 'buffered', 'stored' => 'stored'], \array_column($items, 'data', 'cid'));
    self::assertSame(['expired', 'missing'], $cids);
    self::assertFalse($this->bin->get('expired'));
    self::assertFalse($this->bin->get('expired', TRUE)->valid ?? NULL);
  }

  /**
   * Tests that a delete or an invalidation removes the entry from the buffer.
   */
  public function testDelete(): void {
    foreach (['deleted', 'deleted-too', 'invalidated', 'kept'] as $cid) {
      $this->bin->set($cid, $cid);
    }
    $this->bin->delete('deleted');
    $this->bin->deleteMultiple(['deleted-too']);
    $this->bin->invalidate('invalidated');
    self::assertFalse($this->bin->get('deleted'));
    self::assertFalse($this->bin->get('invalidated'));

    $this->bin->write();
    self::assertNull($this->written('deleted'));
    self::assertNull($this->written('deleted-too'));
    self::assertFalse($this->inner->get('invalidated', TRUE));
    self::assertSame('kept', $this->written('kept'));

    $this->bin->set('buffered', 'buffered');
    $this->bin->deleteAll();
    self::assertFalse($this->bin->get('kept'));
    self::assertFalse($this->bin->get('buffered'));
  }

  /**
   * Tests that a cache tag invalidation keeps the buffered entries, and reaches the decorated bin.
   */
  public function testInvalidateTags(): void {
    $this->inner->set('stored', 'stored', CacheBackendInterface::CACHE_PERMANENT, ['config:filter.format.basic']);
    $this->bin->set('buffered', 'buffered', CacheBackendInterface::CACHE_PERMANENT, ['config:filter.format.basic']);

    $this->bin->invalidateTags(['config:filter.format.basic']);

    self::assertFalse($this->bin->get('stored'));
    self::assertSame('buffered', $this->bin->get('buffered')->data ?? NULL);
  }

  /**
   * Gets the data written to the decorated bin, or null.
   */
  private function written(string $cid): mixed {
    return $this->inner->get($cid)->data ?? NULL;
  }

}
