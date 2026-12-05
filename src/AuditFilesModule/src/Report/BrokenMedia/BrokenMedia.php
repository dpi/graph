<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\BrokenMedia;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\MediaFileLink;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Broken media report.
 *
 * The report lists the media items whose source is a file entity and whose file is not there, as of when the graph was
 * last built. A file is not there when:
 * - the media source field references no file entity that exists. The field is empty, or the file entity was deleted.
 * - the file of the file entity is not on disk or in Flysystem.
 *
 * The media items are in label order. Media of remote content, such as a remote video, are never broken here. The
 * media items and the files are read from the map (MediaFileMap), and filtered by the media `label`.
 *
 * @implements Reports\FileReportInterface<Reports\BrokenMedia\BrokenMediaItemCollection>
 *
 * @internal
 */
final readonly class BrokenMedia implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private MediaFileMap $map,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): BrokenMediaItemCollection {
    return new BrokenMediaItemCollection(
      query: $query,
      count: fn(): int => \count($this->links($query)),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'media-id' => new TranslatableMarkup('Media ID'),
        'label' => new TranslatableMarkup('Media'),
        'bundle' => new TranslatableMarkup('Media type'),
        'uri' => new TranslatableMarkup('File'),
        'problem' => new TranslatableMarkup('Problem'),
      ],
      entries: $this->entries($query),
      row: static fn(BrokenMediaItem $media): array => [
        'media-id' => $media->mediaId,
        'label' => Export\ExportLink::of($media->label, $media->graph),
        'bundle' => $media->bundle,
        'uri' => $media->uri,
        'problem' => (string) $media->problem->label(),
      ],
      categorical: ['bundle', 'problem'],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\BrokenMedia\BrokenMediaItem>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $links = $this->links($query);

    $entries = [];
    foreach ($query->slice($links) as $link) {
      $mediaId = $link->media->drupalEntity->id;
      $entries[] = new BrokenMediaItem(
        mediaId: $mediaId,
        label: $link->props->string('label') ?? $mediaId,
        bundle: $link->props->string('bundle') ?? '',
        problem: $link->fileExists() ? MediaFileProblem::NotOnDisk : MediaFileProblem::NoFile,
        uri: $link->fileProps?->string('uri'),
        graph: $this->files->graph($link->media->id()),
      );
    }

    return [\count($links), $entries];
  }

  /**
   * Finds the broken media whose label and props match the query filter, in label order.
   *
   * @return array<string, \Drupal\auditfiles\MediaFileLink>
   *   The media, keyed by sort key.
   */
  private function links(Reports\ReportQuery $query): array {
    $search = $query->search === NULL ? NULL : \mb_strtolower($query->search);
    $links = [];
    foreach ($this->map->links() as $link) {
      $label = $link->props->string('label') ?? '';
      if (self::broken($link) && ($search === NULL || \str_contains(\mb_strtolower($label), $search)) && $query->matches($link->props)) {
        $links[$label . "\0" . $link->media->id()->value] = $link;
      }
    }
    \ksort($links, \SORT_STRING);

    return $links;
  }

  /**
   * Checks whether the file of a media item is not there.
   *
   * The file is not there when the file entity does not exist, or the file of the file entity is not on disk.
   */
  private static function broken(MediaFileLink $link): bool {
    return !$link->fileExists() || !$link->onDisk;
  }

}
