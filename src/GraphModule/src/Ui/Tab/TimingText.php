<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Profile;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\graph\Ui\Pinto as UiPinto;

/**
 * Shows the time of a query on the Graph tab.
 *
 * @internal
 */
final class TimingText {

  use StringTranslationTrait;

  /**
   * Builds the line of one query, with the query as the title.
   *
   * @return array<string, mixed>
   *   A render array (graph_tab_timing).
   */
  public function line(Bridge\Profile\Timing $timing): array {
    return (new UiPinto\GraphTabTiming(
      time: $this->text($timing),
      query: $timing->query,
    ))();
  }

  /**
   * Formats the time of a query as text.
   *
   * The time is in milliseconds. A shared query is marked, and the figures reported by the store follow when there
   * are any. For example `0.81 ms`, `0.52 ms, shared`, or
   * `0.81 ms, loaded 4 nodes and 3 edges in 0.22 ms, no cache`.
   */
  public function text(Bridge\Profile\Timing $timing): string {
    $ms = \number_format($timing->ms, 2);
    $time = (string) ($timing->shared ? $this->t('@ms ms, shared', ['@ms' => $ms]) : $this->t('@ms ms', ['@ms' => $ms]));
    if ($timing->store === NULL) {
      return $time;
    }

    return (string) $this->t('@time, loaded @nodes and @edges in @load ms, @cache', [
      '@time' => $time,
      '@nodes' => $this->formatPlural($timing->store->nodes, '1 node', '@count nodes'),
      '@edges' => $this->formatPlural($timing->store->edges, '1 edge', '@count edges'),
      '@load' => \number_format($timing->store->ms, 2),
      '@cache' => match ($timing->store->cache) {
        Profile\CacheStatus::Hit => $this->t('from the cache'),
        Profile\CacheStatus::Miss => $this->t('not cached yet'),
        Profile\CacheStatus::Disabled => $this->t('no cache'),
      },
    ]);
  }

}
