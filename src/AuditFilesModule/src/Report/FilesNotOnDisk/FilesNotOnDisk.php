<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesNotOnDisk;

use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Files not on disk report.
 *
 * The report lists the file entities whose file is not on disk or in Flysystem, as of when the graph was last built.
 * The file entities are the file entity nodes with `present` and no edge to a file node (FileNodes::onDisk()), in
 * `uri` order, each with the file entity id.
 *
 * The store selects the file entities without the edge whose `uri` matches the filter (FileNodes). So the report
 * does not read every node or every edge.
 *
 * @implements Reports\FileReportInterface<Reports\FilesNotOnDisk\FileNotOnDiskCollection>
 *
 * @internal
 */
final readonly class FilesNotOnDisk implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): FileNotOnDiskCollection {
    return new FileNotOnDiskCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'file-id' => new TranslatableMarkup('File ID'),
        'label' => new TranslatableMarkup('File'),
        'uri' => new TranslatableMarkup('URI'),
      ],
      entries: $this->entries($query),
      row: static fn(FileNotOnDisk $file): array => [
        'file-id' => $file->fileId,
        'label' => Export\ExportLink::of($file->label, $file->graph),
        'uri' => $file->uri,
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\FilesNotOnDisk\FileNotOnDisk>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $files = [];
    foreach ($this->nodes($query) as $node => $props) {
      $files[($props->string('uri') ?? '') . "\0" . $node->id()->value] = new Node\NodeWithProps($node, $props);
    }
    \ksort($files, \SORT_STRING);

    $entries = [];
    foreach ($query->slice($files) as $file) {
      $fileId = $file->node->drupalEntity->id;
      $entries[] = new FileNotOnDisk(
        fileId: $fileId,
        label: $file->props->string('label') ?? $fileId,
        uri: $file->props->string('uri') ?? '',
        graph: $this->files->graph($file->node->id()),
      );
    }

    return [\count($files), $entries];
  }

  /**
   * Counts the entries that match the query filter, without building the entries.
   *
   * @return int<0, max>
   *   The count.
   */
  private function count(Reports\ReportQuery $query): int {
    $count = 0;
    foreach ($this->nodes($query) as $node => $props) {
      $count++;
    }

    return $count;
  }

  /**
   * Reads the file entities without a file that match the query filter, in no order.
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    yield from $this->files->entities(
      edges: [Filter\EdgeExists::noneOut([FileNodes::onDisk()])],
      text: FileNodes::uriContains($query->search),
      conditions: $query->conditions,
    );
  }

}
