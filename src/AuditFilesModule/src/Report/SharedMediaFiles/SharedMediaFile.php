<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\SharedMediaFiles;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Url;

/**
 * A file entity that two or more media items are of (SharedMediaFiles).
 *
 * @internal
 */
final readonly class SharedMediaFile {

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
   * @param list<Reports\Referrer> $media
   *   The media items of the file, in label order. Each media item links to the media page and the graph page.
   */
  public function __construct(
    public string $fileId,
    public string $label,
    public string $uri,
    public ?Url $url,
    public ?Url $graph,
    public array $media,
  ) {
  }

}
