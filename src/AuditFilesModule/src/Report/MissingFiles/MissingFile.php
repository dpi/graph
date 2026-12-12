<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingFiles;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Url;

/**
 * A file that content links to, and that no file system has (MissingFiles).
 *
 * @internal
 */
final readonly class MissingFile {

  /**
   * @param string $uri
   *   The file `uri`.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file. NULL when the graph page route does not exist (FileNodes::graph()).
   * @param list<Reports\Referrer> $usedBy
   *   The referrers that use the file, and that the current user can view.
   */
  public function __construct(
    public string $uri,
    public ?Url $graph,
    public array $usedBy,
  ) {
  }

}
