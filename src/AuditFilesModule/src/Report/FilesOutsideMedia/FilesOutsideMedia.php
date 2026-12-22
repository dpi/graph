<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesOutsideMedia;

use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Files outside media report.
 *
 * The report lists the file entity nodes with `present` that no media source field references (MediaFileMap). The
 * file entities are in `uri` order, each with the referrers that use the file. A media thumbnail is not listed.
 * Without the media module, the report is not available.
 *
 * @implements Reports\FileReportInterface<Reports\FilesOutsideMedia\FileOutsideMediaCollection>
 *
 * @internal
 */
final readonly class FilesOutsideMedia implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private MediaFileMap $map,
    private Reports\FileReferrers $referrers,
    private ModuleHandlerInterface $moduleHandler,
    private Reports\EntityPages $pages,
  ) {
  }

  public function available(): bool {
    return $this->moduleHandler->moduleExists('media');
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): FileOutsideMediaCollection {
    return new FileOutsideMediaCollection(
      query: $query,
      count: fn(): int => \count($this->nodes($query)),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'file-id' => new TranslatableMarkup('File ID'),
        'label' => new TranslatableMarkup('File'),
        'uri' => new TranslatableMarkup('URI'),
        'used-by' => new TranslatableMarkup('Used by'),
      ],
      entries: $this->entries($query),
      row: static fn(FileOutsideMedia $file): array => [
        'file-id' => $file->fileId,
        'label' => Export\ExportLink::of($file->label, $file->url, $file->graph),
        'uri' => $file->uri,
        'used-by' => Export\ExportTable::referrers($file->usedBy),
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\FilesOutsideMedia\FileOutsideMedia>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $files = $this->nodes($query);

    $entries = [];
    foreach ($this->pages->loaded($query->slice($files), static fn(Node\NodeWithProps $file): array => [$file->node]) as $file) {
      $fileId = $file->node->drupalEntity->id;
      $entries[] = new FileOutsideMedia(
        fileId: $fileId,
        label: $file->props->string('label') ?? $fileId,
        uri: $file->props->string('uri') ?? '',
        url: $this->pages->view($file->node, $file->props),
        graph: $this->files->graph($file->node->id()),
        usedBy: $this->referrers->of($file->node),
      );
    }

    return [\count($files), $entries];
  }

  /**
   * Finds the file entities that no media item is of, whose `uri` matches the query filter, in `uri` order.
   *
   * A media item is of a file entity in a counted revision state (MediaFileMap::isSource()). Media thumbnails are
   * skipped. No file entity is found when the report is not available.
   *
   * @return array<string, \Dpi\Graph\Node\NodeWithProps<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode>>
   *   The nodes, keyed by sort key.
   */
  private function nodes(Reports\ReportQuery $query): array {
    if (!$this->available()) {
      return [];
    }

    $files = [];
    foreach ($this->files->entities(
      text: FileNodes::uriContains($query->search),
      conditions: $query->conditions,
    ) as $node => $props) {
      if (!$this->map->isSource($node->id()) && !$this->map->isThumbnail($node->id())) {
        $files[($props->string('uri') ?? '') . "\0" . $node->id()->value] = new Node\NodeWithProps($node, $props);
      }
    }
    \ksort($files, \SORT_STRING);

    return $files;
  }

}
