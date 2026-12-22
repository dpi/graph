<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotReferenced;

use Drupal\Core\Url;

/**
 * A file entity that Drupal records usage of, and that no content references (UsedNotReferenced).
 *
 * @internal
 */
final readonly class UsedNotReferencedFile {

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
   * @param \Drupal\Core\Url|null $usage
   *   The graph page of the usage node. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $fileId,
    public string $label,
    public string $uri,
    public ?Url $url,
    public ?Url $graph,
    public ?Url $usage,
  ) {
  }

}
