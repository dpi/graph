<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ReferencedNotUsed;

use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Untracked files report.
 *
 * The report lists the file entity nodes with `present` that have an edge from something other than a usage node, and
 * no edge from a usage node (FileUsageSource). The store selects the nodes by edges and `uri` (FileNodes). The file
 * entities are in `uri` order, each with the referrers that use the file. Without the file usage source, the report is
 * not available.
 *
 * The edge from something other than a usage node counts only in a counted revision state (AuditedRevisions). For
 * example, only a draft of a page references a file. The file is listed only when Future is counted.
 *
 * The referrers are found only for the files on the page of the query.
 *
 * @implements Reports\FileReportInterface<Reports\ReferencedNotUsed\ReferencedNotUsedFileCollection>
 *
 * @internal
 */
final readonly class ReferencedNotUsed implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private FileUsageGraphs $graphs,
    private Reports\FileReferrers $referrers,
    private Reports\EntityPages $pages,
  ) {
  }

  public function available(): bool {
    return $this->graphs->audited();
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): ReferencedNotUsedFileCollection {
    return new ReferencedNotUsedFileCollection(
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
        'used-by' => new TranslatableMarkup('Used by'),
      ],
      entries: $this->entries($query),
      row: static fn(ReferencedNotUsedFile $file): array => [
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
   * @return array{int<0, max>, list<Reports\ReferencedNotUsed\ReferencedNotUsedFile>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $files = [];
    foreach ($this->nodes($query) as $node => $props) {
      $files[($props->string('uri') ?? '') . "\0" . $node->id()->value] = new Node\NodeWithProps($node, $props);
    }
    \ksort($files, \SORT_STRING);

    $entries = [];
    foreach ($this->pages->loaded($query->slice($files), static fn(Node\NodeWithProps $file): array => [$file->node]) as $file) {
      $fileId = $file->node->drupalEntity->id;
      $entries[] = new ReferencedNotUsedFile(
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
   * Reads the file entities with a reference and no usage that match the query filter, in no order.
   *
   * No file entity is read when the audited graph does not have the file usage source. The file entities are read once
   * for each counted revision state, and each file entity is returned once.
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    if (!$this->available()) {
      return;
    }
    $read = [];
    foreach ($this->files->revisions->edgeIn([FileNodes::reference()]) as $referenced) {
      $nodes = $this->files->entities(
        edges: [
          $referenced,
          Filter\EdgeExists::noneIn([FileNodes::usage()]),
        ],
        text: FileNodes::uriContains($query->search),
        conditions: $query->conditions,
      );
      foreach ($nodes as $node => $props) {
        if (!isset($read[$node->id()->value])) {
          $read[$node->id()->value] = TRUE;
          yield $node => $props;
        }
      }
    }
  }

}
