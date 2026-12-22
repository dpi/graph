<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Stopwatch\Stopwatch;

/**
 * Splits the File audit diagram data into requests by the time of each part.
 *
 * A part is a piece of the diagram data with a separate time. The parts are the count of each record (count()) and
 * each enabled check (AuditReport). The data is never cached, so each request gets fresh counts and states. Only the
 * last time of each part is cached, in a cache item for each part. The work of a part runs in measure(), which
 * measures and stores the time.
 *
 * A part that takes longer than THRESHOLD gets a separate request. The other parts with a time are packed into
 * requests, slowest first. Each request gets parts until the times add up to THRESHOLD. The parts without a time are
 * split into requests of GROUP_SIZE parts. The diagram script sends the requests at once, so a slow part does not
 * hold back the fast parts.
 *
 * The File audit page lists the requests (requests()). The page is cached with the CACHE_TAG cache tag. The times
 * change a little with every measurement, so the tag is invalidated only when the listed requests are out of date.
 *
 * @internal
 */
final readonly class DiagramRequests {

  /**
   * The cache tag of the pages that list the requests.
   */
  public const CACHE_TAG = 'auditfiles_diagram_requests';

  /**
   * The prefix of the count parts. For example, `count:disk` is the part of the count of files on disk.
   */
  private const COUNT = 'count:';

  /**
   * The time of a slow part, and the time of the fast parts in one request, in seconds.
   */
  private const THRESHOLD = 0.5;

  /**
   * The number of parts without a time in one request.
   */
  private const GROUP_SIZE = 4;

  /**
   * The time of the parts in a listed request before the request is out of date, as a multiple of THRESHOLD.
   */
  private const SLACK = 1.5;

  private const CID_TIME = 'auditfiles:diagram:time:';
  private const CID_REQUESTS = 'auditfiles:diagram:requests';

  public function __construct(
    #[Autowire(service: 'cache.default')]
    private CacheBackendInterface $cache,
    private CacheTagsInvalidatorInterface $invalidator,
    private EnabledReports $enabledReports,
  ) {
  }

  /**
   * Gets the parts of the diagram data.
   *
   * For example, `['count:disk', …, 'count:media', 'orphaned-files', 'files-not-on-disk']` when two checks are
   * enabled.
   *
   * @return list<string>
   *   The count part of each record (count()), then the value of each enabled check (AuditReport).
   */
  public function parts(): array {
    return [
      ...\array_map(self::count(...), Reports\FileReports::RECORDS),
      ...\array_map(static fn(AuditReport $check): string => $check->value, $this->enabledReports->checks()),
    ];
  }

  /**
   * Gets the part of the count of a record.
   *
   * @param string $record
   *   A record from FileReports::RECORDS, such as `disk`.
   *
   * @return string
   *   The part, such as `count:disk`.
   */
  public static function count(string $record): string {
    return self::COUNT . $record;
  }

  /**
   * Gets the requests of the diagram data.
   *
   * The requests are stored, so record() can tell when new times change the requests.
   *
   * @return list<list<string>>
   *   The parts of each request. The parts of a request are in the order of parts().
   */
  public function requests(): array {
    $requests = $this->pack();
    $this->cache->set(self::CID_REQUESTS, $requests);

    return $requests;
  }

  /**
   * Runs the work of a part, and stores the time of the work as the time of the part.
   *
   * @param string $part
   *   A part from parts().
   * @param callable(): T $work
   *   The work of the part, such as counting the entries of a check.
   *
   * @return T
   *   The result of the work.
   *
   * @template T
   */
  public function measure(string $part, callable $work): mixed {
    $stopwatch = new Stopwatch(TRUE);
    $stopwatch->start($part);
    $result = $work();
    $this->record([$part => $stopwatch->stop($part)->getDuration() / 1000]);

    return $result;
  }

  /**
   * Stores the time of each part.
   *
   * The CACHE_TAG cache tag is invalidated when the new times make the stored requests out of date (outdated()).
   *
   * @param array<string, float> $seconds
   *   The time of each part in seconds, keyed by part.
   */
  public function record(array $seconds): void {
    foreach ($seconds as $part => $time) {
      $this->cache->set(self::CID_TIME . $part, $time);
    }

    // The times are read again, so the requests include the times that other requests stored meanwhile.
    $requests = $this->pack();
    $stored = $this->cache->get(self::CID_REQUESTS);
    if ($stored === FALSE || !\is_array($stored->data) || $this->outdated($stored->data, $requests)) {
      $this->cache->set(self::CID_REQUESTS, $requests);
      $this->invalidator->invalidateTags([self::CACHE_TAG]);
    }
  }

  /**
   * Checks whether the stored requests are out of date.
   *
   * The stored requests are out of date in three cases. The parts changed. The new times need fewer requests. Or the
   * parts of a stored request with several parts now take longer than THRESHOLD times SLACK. A different order of
   * the same parts is not out of date, so a small change of the times does not invalidate the page.
   *
   * @param array<mixed> $stored
   *   The requests from requests() or from an earlier call.
   * @param list<list<string>> $requests
   *   The requests of the new times.
   */
  private function outdated(array $stored, array $requests): bool {
    $times = $this->times();
    $listed = [];
    foreach ($stored as $group) {
      if (!\is_array($group)) {
        return TRUE;
      }
      $total = 0.0;
      foreach ($group as $part) {
        $listed[] = $part;
        $total += \is_string($part) ? $times[$part] ?? 0.0 : 0.0;
      }
      if (\count($group) > 1 && $total > self::THRESHOLD * self::SLACK) {
        return TRUE;
      }
    }
    $parts = $this->parts();
    \sort($listed);
    \sort($parts);

    return $listed !== $parts || \count($requests) < \count($stored);
  }

  /**
   * Gets the cached time of each part.
   *
   * @return array<string, float>
   *   The last time in seconds, keyed by part. A part without a cached time is missing.
   */
  private function times(): array {
    $cids = \array_map(static fn(string $part): string => self::CID_TIME . $part, $this->parts());
    $times = [];
    foreach ($this->cache->getMultiple($cids) as $cid => $item) {
      if (\is_float($item->data)) {
        $times[\substr($cid, \strlen(self::CID_TIME))] = $item->data;
      }
    }

    return $times;
  }

  /**
   * Packs the parts into requests by the cached time of each part.
   *
   * Each slow part is first and alone in a request. Then the parts without a time are in requests of GROUP_SIZE
   * parts. Then the fast parts are added slowest first. Each fast part goes in the first request of fast parts with
   * room for the time of the part.
   *
   * @return list<list<string>>
   *   The parts of each request, in the order of parts().
   */
  private function pack(): array {
    $parts = $this->parts();
    $times = $this->times();

    $slow = [];
    $unknown = [];
    $fast = [];
    foreach ($parts as $part) {
      $time = $times[$part] ?? NULL;
      match (TRUE) {
        $time === NULL => $unknown[] = $part,
        $time > self::THRESHOLD => $slow[] = [$part],
        default => $fast[$part] = $time,
      };
    }
    // The sort is stable, so parts of the same time stay in the order of parts().
    \arsort($fast);

    $packed = [];
    $totals = [];
    foreach ($fast as $part => $time) {
      foreach ($totals as $i => $total) {
        if ($total + $time <= self::THRESHOLD) {
          $packed[$i][] = $part;
          $totals[$i] += $time;
          continue 2;
        }
      }
      $packed[] = [$part];
      $totals[] = $time;
    }

    $ordered = \array_map(static fn(array $group): array => \array_intersect($parts, $group) |> \array_values(...), $packed);

    return [...$slow, ...\array_chunk($unknown, self::GROUP_SIZE), ...$ordered];
  }

}
