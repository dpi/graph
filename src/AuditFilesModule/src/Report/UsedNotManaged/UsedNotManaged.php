<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotManaged;

use Dpi\Graph\Filter;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Dangling usage report.
 *
 * The report lists the file entity nodes without `present` that a usage node (FileUsageSource) links to, in file id
 * order.
 *
 * The store selects the nodes (FileNodes), so no other node is read. These nodes have no `uri`, so the filter matches
 * the file id, and the report applies the filter in PHP. Without the file usage source, the report is not available.
 *
 * @implements Reports\FileReportInterface<Reports\UsedNotManaged\UsedNotManagedFileCollection>
 *
 * @internal
 */
final readonly class UsedNotManaged implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private FileUsageGraphs $graphs,
  ) {
  }

  public function available(): bool {
    return $this->graphs->audited();
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): UsedNotManagedFileCollection {
    return new UsedNotManagedFileCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'file-id' => new TranslatableMarkup('File ID'),
      ],
      entries: $this->entries($query),
      row: static fn(UsedNotManagedFile $file): array => [
        'file-id' => Export\ExportLink::of($file->fileId, $file->graph),
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\UsedNotManaged\UsedNotManagedFile>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $files = [];
    foreach ($this->nodes($query) as $node) {
      $files[$node->drupalEntity->id] = $node;
    }
    \ksort($files, \SORT_NATURAL);

    $entries = [];
    foreach ($query->slice($files) as $node) {
      $fileId = $node->drupalEntity->id;
      $entries[] = new UsedNotManagedFile(
        fileId: $fileId,
        graph: $this->files->graph($node->id()),
        usage: $this->files->graph(FileUsageNode::of($fileId)->id()),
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
    foreach ($this->nodes($query) as $node) {
      $count++;
    }

    return $count;
  }

  /**
   * Reads the file entity nodes without `present` whose file id matches the query filter, in no order.
   *
   * No node is read when the audited graph does not have the file usage source.
   *
   * @return \Generator<int, \Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    if (!$this->available()) {
      return;
    }
    // A reference to a deleted file entity (the `missing-entities` feature) also links to such a node, so only usage
    // edges count.
    foreach ($this->files->entities(
      present: FALSE,
      edges: [Filter\EdgeExists::in([FileNodes::usage()])],
      conditions: $query->conditions,
    ) as $node => $props) {
      if ($query->search === NULL || \mb_stripos($node->drupalEntity->id, $query->search) !== FALSE) {
        yield $node;
      }
    }
  }

}
