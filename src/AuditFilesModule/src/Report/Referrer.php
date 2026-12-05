<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Drupal\Core\Url;

/**
 * Content that uses a file, and that the current user can view.
 *
 * A referrer is the same as an entry in "Used by" on the Graph tab of the file. The referrer is the page, not the
 * paragraph of the page.
 *
 * @internal
 */
final readonly class Referrer {

  /**
   * @param string $label
   *   The referrer label.
   * @param \Drupal\Core\Url|null $url
   *   The referrer page. NULL when the referrer has no page.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the referrer, which shows the path from the referrer to the file. NULL when the graph page
   *   route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $label,
    public ?Url $url,
    public ?Url $graph,
  ) {
  }

}
