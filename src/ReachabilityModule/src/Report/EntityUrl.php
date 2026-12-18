<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;

/**
 * A URL of another site that an entity uses (EntityUrls), in one report.
 *
 * @internal
 */
final readonly class EntityUrl {

  /**
   * @param \Drupal\reachability\Report\ReachabilityReport $report
   *   The report of the use: Media when the entity uses the URL as remote media, else Links.
   * @param \Drupal\reachability\Report\UrlEntry $entry
   *   The URL, with the last fetch of the use of the report.
   * @param bool $tracked
   *   Whether the URL table has the URL with the use of the report.
   * @param \Dpi\Graph\Bridge\Drupal\Usage\Usage $usage
   *   How the entity uses the URL, as the Uses search of the Graph tab found it.
   */
  public function __construct(
    public ReachabilityReport $report,
    public UrlEntry $entry,
    public bool $tracked,
    public Bridge\Usage\Usage $usage,
  ) {
  }

}
