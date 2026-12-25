<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

/**
 * The count of what uses a URL of a report, and the number of rows of the Used by table of the URL.
 *
 * @internal
 */
final readonly class UsedByCount {

  /**
   * @param int<0, max> $uses
   *   The count that the report shows for the URL.
   * @param int<0, max> $rows
   *   The number of rows that the report expects of the Used by table (UsedByTable). The skeleton of the Used by panel
   *   has that number of rows.
   */
  private function __construct(
    public int $uses,
    public int $rows,
  ) {
  }

  /**
   * Creates the count of a URL of the Media report.
   *
   * The table has a row for each media item, then a row for each use of the media item, or one row with a note when
   * nothing uses the media item. The uses without a media item have a row each, after a row with a heading.
   *
   * @param list<int<0, max>> $mediaItems
   *   The count of what uses each media item of the URL.
   * @param int<0, max> $withoutMediaItem
   *   The number of uses without a media item.
   */
  public static function ofMedia(array $mediaItems, int $withoutMediaItem): self {
    $rows = $withoutMediaItem === 0 ? 0 : 1 + $withoutMediaItem;
    foreach ($mediaItems as $uses) {
      $rows += 1 + \max(1, $uses);
    }

    return new self(
      uses: \array_sum($mediaItems) + $withoutMediaItem,
      rows: $rows,
    );
  }

}
