<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\OrphanedFiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;

/**
 * The Orphaned files report.
 *
 * The report lists the files on disk or in Flysystem that no file entity has, as of when the graph was last built. The
 * files are the file nodes that are `orphaned` (DrupalFileSystemSource), in `uri` order.
 *
 * Nothing references an orphaned file, so the Graph tab of an entity never reaches the file. This report lists the
 * orphaned files instead.
 *
 * The store selects the orphaned files whose `uri` matches the filter (FileNodes), so no other node is read.
 *
 * @implements Reports\FileReportInterface<Reports\OrphanedFiles\OrphanedFileCollection>
 *
 * @internal
 */
final readonly class OrphanedFiles implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private GraphEntities $entities,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): OrphanedFileCollection {
    return new OrphanedFileCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'uri' => new TranslatableMarkup('File'),
        'size' => new TranslatableMarkup('Size (bytes)'),
        'modified' => new TranslatableMarkup('Modified'),
      ],
      entries: $this->entries($query),
      row: static fn(OrphanedFile $file): array => [
        'uri' => Export\ExportLink::of($file->uri, $file->url, $file->graph),
        'size' => $file->size,
        'modified' => Export\ExportTable::time($file->modified),
      ],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\OrphanedFiles\OrphanedFile>}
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
      $entries[] = new OrphanedFile(
        uri: (string) $file->props->string('uri'),
        size: $file->props->int('size'),
        modified: $file->props->int('modified'),
        url: $this->entities->fileUrl($file->node),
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
   * Reads the orphaned files with a uri that match the query filter, in no order.
   *
   * @return \Generator<\Dpi\Graph\Source\FileSystem\FileNodeInterface, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    foreach ($this->files->files(
      conditions: [Filter\Condition::eq(Bridge\Source\DrupalFileSystemSource::ORPHANED, TRUE), ...$query->conditions],
      text: FileNodes::uriContains($query->search),
    ) as $node => $props) {
      if ($props->string('uri') !== NULL) {
        yield $node => $props;
      }
    }
  }

}
