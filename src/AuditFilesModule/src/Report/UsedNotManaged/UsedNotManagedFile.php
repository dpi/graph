<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotManaged;

use Drupal\Core\Url;

/**
 * A file id that Drupal records usage of, and that no file entity has (UsedNotManaged).
 *
 * @internal
 */
final readonly class UsedNotManagedFile {

  /**
   * @param string $fileId
   *   The file id.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the file id, which shows the usage. NULL when the graph page route does not exist (FileNodes::graph()).
   * @param \Drupal\Core\Url|null $usage
   *   The graph page of the usage node. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $fileId,
    public ?Url $graph,
    public ?Url $usage,
  ) {
  }

}
