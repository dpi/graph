<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\BrokenMedia;

use Drupal\Core\Url;

/**
 * A media item whose file is not there (BrokenMedia).
 *
 * @internal
 */
final readonly class BrokenMediaItem {

  /**
   * @param string $mediaId
   *   The media item id.
   * @param string $label
   *   The media item label, or the media item id without a label.
   * @param string $bundle
   *   The media type of the media item.
   * @param MediaFileProblem $problem
   *   The reason that the file of the media item is not there.
   * @param string|null $uri
   *   The file entity `uri`. NULL without a file entity.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the media item. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $mediaId,
    public string $label,
    public string $bundle,
    public MediaFileProblem $problem,
    public ?string $uri,
    public ?Url $graph,
  ) {
  }

}
