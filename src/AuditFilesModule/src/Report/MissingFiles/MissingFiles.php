<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingFiles;

use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Dpi\Graph\Source;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The Broken file links report.
 *
 * The report lists the file nodes without `present` (FileNodeInterface::PRESENT), in `uri` order, each with the
 * referrers that use the file.
 *
 * The store selects the missing files whose `uri` matches the filter (FileNodes), so no other node is read. The
 * referrers are found only for the files on the page of the query.
 *
 * @implements Reports\FileReportInterface<Reports\MissingFiles\MissingFileCollection>
 *
 * @internal
 */
final readonly class MissingFiles implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private Reports\FileReferrers $referrers,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): MissingFileCollection {
    return new MissingFileCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'uri' => new TranslatableMarkup('File'),
        'used-by' => new TranslatableMarkup('Used by'),
      ],
      entries: $this->entries($query),
      row: static fn(MissingFile $file): array => [
        'uri' => Export\ExportLink::of($file->uri, $file->graph),
        'used-by' => Export\ExportTable::referrers($file->usedBy),
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\MissingFiles\MissingFile>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $files = [];
    foreach ($this->nodes($query) as $node => $props) {
      $files[(string) $props->string('uri')] = new Node\NodeWithProps($node, $props);
    }
    \ksort($files, \SORT_STRING);

    $entries = [];
    foreach ($query->slice($files) as $file) {
      $entries[] = new MissingFile(
        uri: (string) $file->props->string('uri'),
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
   * Reads the missing files with a uri that match the query filter, in no order.
   *
   * A file is read when content links to the file in a counted revision state (AuditedRevisions). The files are read
   * once for each counted state, and each file is returned once.
   *
   * @return \Generator<\Dpi\Graph\Source\FileSystem\FileNodeInterface, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    $read = [];
    foreach ($this->files->revisions->edgeIn() as $linked) {
      $nodes = $this->files->files(
        conditions: [Filter\Condition::ne(Source\FileSystem\FileNodeInterface::PRESENT, TRUE), ...$query->conditions],
        text: FileNodes::uriContains($query->search),
        edges: [$linked],
      );
      foreach ($nodes as $node => $props) {
        if ($props->string('uri') !== NULL && !isset($read[$node->id()->value])) {
          $read[$node->id()->value] = TRUE;
          yield $node => $props;
        }
      }
    }
  }

}
