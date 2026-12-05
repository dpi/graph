<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\Node;
use Dpi\Graph\Source;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;

/**
 * The Files on disk report.
 *
 * The report lists the files on disk or in Flysystem, as of when the graph was last built. The files are the file nodes
 * that are `present`, in `uri` order, as the filter selects (DiskFileFilter, filtered()).
 *
 * The report lists every file, or the files directly in one directory. The store selects the files of a directory by
 * the node `scheme` and `directory` (FileNodeProps). The store selects a kind of file system by the node id prefix
 * (FileNodes). So no other node and no edge is read.
 *
 * The files match the query conditions (ReportQuery). The directories count the files that match the props filter
 * (DiskFileFilter::$propsFilter). Both come from the `props` of the page.
 *
 * @implements Reports\FileReportInterface<Reports\DiskFiles\DiskFileCollection>
 *
 * @internal
 */
final readonly class DiskFiles implements Reports\FileReportInterface {

  /**
   * Selects the files that the report lists.
   */
  private DiskFileFilter $filter;

  public function __construct(
    private FileNodes $files,
    private GraphEntities $entities,
  ) {
    $this->filter = new DiskFileFilter();
  }

  /**
   * Creates a copy of the report that lists the files of a filter.
   */
  public function filtered(DiskFileFilter $filter): self {
    return clone($this, ['filter' => $filter]);
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): DiskFileCollection {
    return new DiskFileCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'uri' => new TranslatableMarkup('File'),
        'file-system' => new TranslatableMarkup('File system'),
        'size' => new TranslatableMarkup('Size (bytes)'),
        'modified' => new TranslatableMarkup('Modified'),
        'file-entity' => new TranslatableMarkup('File entity'),
      ],
      entries: $this->entries($query),
      row: static fn(DiskFile $file): array => [
        'uri' => Export\ExportLink::of($file->uri, $file->url, $file->graph),
        'file-system' => $file->kind === NULL ? NULL : (string) $file->kind->label(),
        'size' => $file->size,
        'modified' => Export\ExportTable::time($file->modified),
        'file-entity' => match ($file->fileEntity) {
          TRUE => (string) new TranslatableMarkup('Yes'),
          FALSE => (string) new TranslatableMarkup('No'),
          NULL => NULL,
        },
      ],
      categorical: ['file-system', 'file-entity'],
    );
  }

  /**
   * Lists the subdirectories of the filter directory, by directory.
   *
   * Without a scheme, the subdirectories are the root of each scheme. Each subdirectory has the number and the total
   * size of the files below, of the files that match the props filter. The subdirectories are in name order. Returns an
   * empty list for every file.
   *
   * The store selects the files below the directory by the node `directory`. So a directory deep in a scheme reads
   * only the files below the directory.
   *
   * @return list<Reports\DiskFiles\DiskDirectory>
   *   The directories.
   */
  public function directories(): array {
    if (!$this->filter->byDirectory) {
      return [];
    }
    $scheme = $this->filter->scheme;
    $parent = $this->filter->directory;
    $conditions = [Filter\Condition::eq(Source\FileSystem\FileNodeInterface::PRESENT, TRUE), ...$this->filter->propsFilter->conditions()];
    $text = [];
    if ($scheme !== NULL) {
      $conditions[] = Filter\Condition::eq('scheme', $scheme);
      if ($parent === '') {
        $conditions[] = Filter\Condition::ne('directory', '');
      }
      else {
        $text[] = Filter\TextMatch::startsWith('directory', $parent . '/');
      }
    }

    $directories = [];
    foreach ($this->files->files($conditions, $text, $this->filter->kind) as $props) {
      $fileScheme = $props->string('scheme');
      $directory = $props->string('directory');
      // A file node in a graph that was built before file nodes had a `directory`.
      if ($fileScheme === NULL || $directory === NULL) {
        continue;
      }
      if ($scheme === NULL) {
        $directory = '';
      }
      else {
        $rest = $parent === '' ? $directory : \substr($directory, \strlen($parent) + 1);
        $name = \explode('/', $rest, 2)[0];
        $directory = $parent === '' ? $name : $parent . '/' . $name;
      }
      $key = $fileScheme . '://' . $directory;
      $directories[$key] ??= ['scheme' => $fileScheme, 'directory' => $directory, 'files' => 0, 'size' => 0];
      $directories[$key]['files']++;
      $directories[$key]['size'] += \max(0, $props->int('size') ?? 0);
    }
    \ksort($directories, \SORT_STRING);

    return \array_map(static fn(array $directory): DiskDirectory => new DiskDirectory(...$directory), $directories) |> \array_values(...);
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\DiskFiles\DiskFile>}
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
      $orphaned = $file->props->bool(Bridge\Source\DrupalFileSystemSource::ORPHANED);
      $entries[] = new DiskFile(
        uri: (string) $file->props->string('uri'),
        name: \basename($file->node->uri()->path),
        kind: FileSystemKind::of($file->node),
        size: $file->props->int('size'),
        modified: $file->props->int('modified'),
        fileEntity: $orphaned === NULL ? NULL : !$orphaned,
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
   * Reads the files with a `uri` that match the filter and the query filter, in no order.
   *
   * The files are every file, or the files directly in the filter directory. By directory without a scheme, no file is
   * read.
   *
   * @return \Generator<\Dpi\Graph\Source\FileSystem\FileNodeInterface, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    $conditions = [Filter\Condition::eq(Source\FileSystem\FileNodeInterface::PRESENT, TRUE), ...$query->conditions];
    if ($this->filter->byDirectory) {
      if ($this->filter->scheme === NULL) {
        return;
      }
      $conditions[] = Filter\Condition::eq('scheme', $this->filter->scheme);
      $conditions[] = Filter\Condition::eq('directory', $this->filter->directory);
    }
    foreach ($this->files->files($conditions, FileNodes::uriContains($query->search), $this->filter->kind) as $node => $props) {
      if ($props->string('uri') !== NULL) {
        yield $node => $props;
      }
    }
  }

}
