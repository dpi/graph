<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * How much of the query profile the Graph tab shows.
 *
 * The Graph tab shows nothing, the total for each section, or the totals with the timings of the search and of each
 * row. Each setting with timings can also show the figures reported by the store.
 */
enum GraphProfiling: string {

  case Off = 'off';
  case Totals = 'totals';
  case Timings = 'timings';
  case Store = 'store';

  /**
   * Gets how much the queries are profiled for the setting.
   *
   * A total needs every query to be timed.
   */
  public function profiling(): Bridge\Profile\Profiling {
    return match ($this) {
      self::Off => Bridge\Profile\Profiling::Off,
      self::Totals, self::Timings => Bridge\Profile\Profiling::Timings,
      self::Store => Bridge\Profile\Profiling::Store,
    };
  }

  /**
   * Checks whether the timings of the search and of each row are shown, as well as the totals.
   */
  public function perRow(): bool {
    return $this === self::Timings || $this === self::Store;
  }

}
