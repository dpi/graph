<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MediaFiles;

use Drupal\Core\Url;

/**
 * A media item whose source is a file entity (MediaFiles).
 *
 * @internal
 */
final readonly class MediaFile {

  /**
   * @param string $mediaId
   *   The media item id.
   * @param string $label
   *   The media item label, or the media item id without a label.
   * @param string $bundle
   *   The media type of the media item.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the media item. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $mediaId,
    public string $label,
    public string $bundle,
    public ?Url $graph,
  ) {
  }

}
