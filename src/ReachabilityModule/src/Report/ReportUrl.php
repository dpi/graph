<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Id\NodeId;

/**
 * A URL of a report, as a route gets the URL from the hash in the path (UrlHistories::reportUrl()).
 *
 * @internal
 */
final readonly class ReportUrl {

  /**
   * @param \Drupal\reachability\Report\ReachabilityReport $report
   *   The report. The URL table has the URL with the use of the report.
   * @param string $hash
   *   The hash of the URL, the key of the URL table.
   * @param string $url
   *   The canonical URL.
   * @param \Dpi\Graph\Id\NodeId|null $remote
   *   The id that a sync of the graph gives the remote node of the URL. The graph is not read, so the graph may not
   *   have the node. NULL when the URL is not a URL of another site.
   */
  public function __construct(
    public ReachabilityReport $report,
    public string $hash,
    public string $url,
    public ?NodeId $remote,
  ) {
  }

}
