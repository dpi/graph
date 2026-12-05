<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\OrphanedFiles;

use Drupal\Core\Url;

/**
 * A file on disk or in Flysystem that no file entity has (OrphanedFiles).
 *
 * @internal
 */
final readonly class OrphanedFile {

  /**
   * @param string $uri
   *   The file `uri`.
   * @param int|null $size
   *   The file size, in bytes. NULL when the file system has no size.
   * @param int|null $modified
   *   When the file was last modified, as a Unix timestamp. NULL when the file system has no time.
   * @param \Drupal\Core\Url|null $url
   *   The file URL, when the web server serves the file. NULL for a file that Drupal does not serve, such as an
   *   orphaned private file, which has no file entity to grant access.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $uri,
    public ?int $size,
    public ?int $modified,
    public ?Url $url,
    public ?Url $graph,
  ) {
  }

}
