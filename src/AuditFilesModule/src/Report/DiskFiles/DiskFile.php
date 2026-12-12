<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles;

use Drupal\auditfiles\FileSystemKind;
use Drupal\Core\Url;

/**
 * A file in the site file systems (DiskFiles).
 *
 * @internal
 */
final readonly class DiskFile {

  /**
   * @param string $uri
   *   The file `uri`.
   * @param string $name
   *   The file name, which is the last segment of the file path.
   * @param \Drupal\auditfiles\FileSystemKind|null $kind
   *   The file system kind of the file. NULL for a file node of another class.
   * @param int|null $size
   *   The file size, in bytes. NULL when the file system has no size.
   * @param int|null $modified
   *   When the file was last modified, as a Unix timestamp. NULL when the file system has no time.
   * @param bool|null $fileEntity
   *   Whether a file entity has the file. NULL when the graph has no file entities.
   * @param \Drupal\Core\Url|null $url
   *   The file URL, when the user can download the file (GraphEntities::fileUrl()).
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $uri,
    public string $name,
    public ?FileSystemKind $kind,
    public ?int $size,
    public ?int $modified,
    public ?bool $fileEntity,
    public ?Url $url,
    public ?Url $graph,
  ) {
  }

}
