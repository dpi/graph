<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ManagedNotUsed;

use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Unused files report.
 *
 * The report lists the file entities that Drupal records no usage of. The file entities are the file entity nodes with
 * `present` and no edge from a usage node (FileUsageSource), in `uri` order.
 *
 * The store selects the file entities without a usage edge whose `uri` matches the filter (FileNodes). So the report
 * does not read every node or every edge.
 *
 * When the audited graph does not have the file usage source, no file has usage. So the report is not available, and
 * does not list every file.
 *
 * @implements Reports\FileReportInterface<Reports\ManagedNotUsed\ManagedNotUsedFileCollection>
 *
 * @internal
 */
final readonly class ManagedNotUsed implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private FileUsageGraphs $graphs,
    private Reports\EntityPages $pages,
  ) {
  }

  public function available(): bool {
    return $this->graphs->audited();
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): ManagedNotUsedFileCollection {
    return new ManagedNotUsedFileCollection(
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
      row: static fn(ManagedNotUsedFile $file): array => [
        'file-id' => $file->fileId,
        'label' => Export\ExportLink::of($file->label, $file->url, $file->graph),
        'uri' => $file->uri,
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\ManagedNotUsed\ManagedNotUsedFile>}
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
      $entries[] = new ManagedNotUsedFile(
        fileId: $fileId,
        label: $file->props->string('label') ?? $fileId,
        uri: $file->props->string('uri') ?? '',
        url: $this->pages->view($file->node, $file->props),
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
   * Reads the file entities without usage that match the query filter, in no order.
   *
   * No file entity is read when the audited graph does not have the file usage source.
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    if ($this->available()) {
      yield from $this->files->entities(
        edges: [Filter\EdgeExists::noneIn([FileNodes::usage()])],
        text: FileNodes::uriContains($query->search),
        conditions: $query->conditions,
      );
    }
  }

}
