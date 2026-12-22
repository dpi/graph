<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesOutsideMedia;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Url;

/**
 * A file entity that no media item is of (FilesOutsideMedia).
 *
 * @internal
 */
final readonly class FileOutsideMedia {

  /**
   * @param string $fileId
   *   The file entity id.
   * @param string $label
   *   The file entity label, or the file entity id without a label.
   * @param string $uri
   *   The file entity `uri`. Empty when the file entity has no `uri`.
   * @param \Drupal\Core\Url|null $url
   *   The file URL, when the user can download the file (EntityPages::view()).
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file entity. NULL when the graph page route does not exist (FileNodes::graph()).
   * @param list<Reports\Referrer> $usedBy
   *   The referrers that use the file (FileReferrers).
   */
  public function __construct(
    public string $fileId,
    public string $label,
    public string $uri,
    public ?Url $url,
    public ?Url $graph,
    public array $usedBy,
  ) {
  }

}
