<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UnusedMedia;

use Drupal\Core\Url;

/**
 * A media item of a file that nothing references or embeds (UnusedMedia).
 *
 * @internal
 */
final readonly class UnusedMediaItem {

  /**
   * @param string $mediaId
   *   The media item id.
   * @param string $label
   *   The media item label, or the media item id without a label.
   * @param string $bundle
   *   The id of the media type of the media item.
   * @param string $bundleLabel
   *   The label of the media type, or the id when the media type has no label.
   * @param \Drupal\Core\Url|null $url
   *   The media page. NULL when the user cannot view the media item.
   * @param \Drupal\Core\Url|null $edit
   *   The media edit form. NULL when the user cannot update the media item.
   * @param \Drupal\Core\Url|null $graph
   *   The graph page of the media item. NULL when the graph page route does not exist (FileNodes::graph()).
   */
  public function __construct(
    public string $mediaId,
    public string $label,
    public string $bundle,
    public string $bundleLabel,
    public ?Url $url,
    public ?Url $edit,
    public ?Url $graph,
  ) {
  }

}
