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
   *   The id of the media type of the media item.
   * @param string $bundleLabel
   *   The label of the media type, or the id when the media type has no label.
   * @param MediaFileProblem $problem
   *   The reason that the file of the media item is not there.
   * @param string|null $uri
   *   The file entity `uri`. NULL without a file entity.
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
    public MediaFileProblem $problem,
    public ?string $uri,
    public ?Url $url,
    public ?Url $edit,
    public ?Url $graph,
  ) {
  }

}
