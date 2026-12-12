<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesNotOnDisk;

use Drupal\Core\Url;

/**
 * A file entity whose file is not in the site file systems (FilesNotOnDisk).
 *
 * @internal
 */
final readonly class FileNotOnDisk {

  /**
   * @param string $fileId
   *   The file entity id.
   * @param string $label
   *   The file entity label, or the file entity id without a label.
   * @param string $uri
   *   The file entity `uri`. Empty when the file entity has no `uri`.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file entity. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $fileId,
    public string $label,
    public string $uri,
    public ?Url $graph,
  ) {
  }

}
