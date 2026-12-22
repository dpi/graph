<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Source;
use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\ReportState;
use Drupal\auditfiles\Source\FileUsageSource;
use Psr\Container\ContainerInterface;

/**
 * Gets the state of each enabled check, and the count of each record.
 *
 * The File audit diagram (FileAuditController) and the status report (AuditfilesRequirements) both show the states
 * and counts. A check (AuditReport::isCheck()) is failing when the check lists entries.
 *
 * The state of a check counts the entries (EntryCollection::count()) without building the entries.
 *
 * The graph is the audited graph (auditfiles.graph_store), the same as for the reports.
 *
 * @internal
 */
final readonly class FileReports {

  /**
   * The records that the checks check (AuditReport::record()).
   */
  public const RECORDS = [
    'disk',
    'file-entity',
    'usage',
    'references',
    'media',
  ];

  /**
   * The number of nodes whose edges are read in one query.
   */
  private const CHUNK = 500;

  /**
   * @param \Dpi\Graph\GraphStoreInterface $graph
   *   The audited graph.
   * @param \Drupal\auditfiles\FileNodes $files
   *   Reads the file nodes.
   * @param \Drupal\auditfiles\FileUsageGraphs $graphs
   *   Checks whether the audited graph has the file usage source.
   * @param \Psr\Container\ContainerInterface $reports
   *   The service of each enabled check, keyed by check (AuditReport), from AuditReportsPass.
   */
  public function __construct(
    private GraphStoreInterface $graph,
    private FileNodes $files,
    private FileUsageGraphs $graphs,
    private ContainerInterface $reports,
  ) {
  }

  /**
   * Gets the state of a check, and the number of entries that the check lists.
   *
   * The state is:
   * - empty when the checked record is empty, the check cannot read the graph, or the check is disabled.
   * - failing when the check lists entries.
   * - ok otherwise.
   *
   * @param \Drupal\auditfiles\AuditReport $check
   *   The check.
   * @param int|null $checked
   *   The count of the checked record in the graph (counts()). NULL when the record cannot be counted.
   *
   * @return array{\Drupal\auditfiles\ReportState, int}
   *   The state, then the number of entries. The number is 0 unless the check is failing.
   */
  public function state(AuditReport $check, ?int $checked): array {
    return $checked === NULL || $checked === 0 ? [ReportState::Empty, 0] : $this->findings($check);
  }

  /**
   * Gets the state of a check without the count of the checked record.
   *
   * @return array{\Drupal\auditfiles\ReportState, int}
   *   The state, then the number of entries. The number is 0 unless the check is failing.
   */
  public function findings(AuditReport $check): array {
    if (!$this->reports->has($check->value)) {
      return [ReportState::Empty, 0];
    }
    $report = $this->reports->get($check->value);
    \assert($report instanceof FileReportInterface);
    // A usage report, when the audited graph does not have the file usage source.
    if (!$report->available()) {
      return [ReportState::Empty, 0];
    }
    try {
      // Counts the entries without building the entries.
      $entries = \count($report->entries());
    }
    catch (\Exception) {
      // The report page shows the error.
      return [ReportState::Empty, 0];
    }

    return $entries > 0 ? [ReportState::Failing, $entries] : [ReportState::Ok, 0];
  }

  /**
   * Counts the items of each record in the graph.
   *
   * @return array<string, int|null>
   *   The counts, keyed by record, in the order of RECORDS. Each count is the same as from count().
   */
  public function counts(): array {
    return \array_combine(self::RECORDS, \array_map($this->count(...), self::RECORDS));
  }

  /**
   * Counts the items of one record in the graph.
   *
   * The records are:
   * - `disk`: the files in the site file systems.
   * - `file-entity`: the file entities.
   * - `usage`: the files that Drupal records usage of.
   * - `references`: the references to files in content. A reference is an edge to a file entity, such as from a file
   *   or image field, or an edge to a file, such as from a link in text. Only the edges in a counted revision state are
   *   counted (AuditedRevisions).
   * - `media`: the media of a file entity (FileNodes::media()).
   *
   * Each record is counted separately, so the File audit diagram can fetch each count in a separate request. The
   * references count reads the files and the file entities again.
   *
   * @phpstan-param value-of<self::RECORDS> $record
   *
   * @return int|null
   *   The count. `usage` is NULL when the audited graph does not have the file usage source. The count is NULL when the
   *   graph cannot be read.
   */
  public function count(string $record): ?int {
    try {
      return match ($record) {
        'disk' => $this->disk(),
        'file-entity' => \iterator_count($this->files->entities()),
        'usage' => $this->usage(),
        'references' => $this->references(),
        'media' => \iterator_count($this->files->media()),
      };
    }
    catch (\Exception) {
      // The graph cannot be read. For example, a graph that was never built has no schema.
      return NULL;
    }
  }

  /**
   * Counts the files that are present on disk.
   *
   * @throws \Exception
   *   When the graph cannot be read.
   */
  private function disk(): int {
    $disk = 0;
    foreach ($this->files->files() as $props) {
      if ($props->bool(Source\FileSystem\FileNodeInterface::PRESENT) === TRUE) {
        $disk++;
      }
    }

    return $disk;
  }

  /**
   * Counts the usage edges, or gets NULL when the audited graph does not have the file usage source.
   *
   * @throws \Exception
   *   When the graph cannot be read.
   */
  private function usage(): ?int {
    if (!$this->graphs->audited()) {
      return NULL;
    }

    return \iterator_count($this->graph->edges(new Filter\Criteria\EdgeCriteria(conditions: [FileNodes::usage()])));
  }

  /**
   * Counts the references to files in content.
   *
   * @throws \Exception
   *   When the graph cannot be read.
   */
  private function references(): int {
    $files = [];
    foreach ($this->files->files() as $node => $props) {
      $files[] = $node->id();
    }
    $entities = [];
    foreach ($this->files->entities() as $node => $props) {
      $entities[] = $node->id();
    }

    // The edge from a file entity to the file, and the edge from a usage node to the file entity, are not references in
    // content.
    return $this->edgesTo($entities, FileUsageSource::RELATION) + $this->edgesTo($files, Bridge\Source\Edge\Relation::FILE);
  }

  /**
   * Counts the edges to the nodes in a counted revision state, except the edges of one relation.
   *
   * @param list<\Dpi\Graph\Id\NodeId> $nodes
   *   The nodes.
   * @param string $relation
   *   The relation whose edges are not counted.
   */
  private function edgesTo(array $nodes, string $relation): int {
    $count = 0;
    foreach (\array_chunk($nodes, self::CHUNK) as $chunk) {
      foreach ($this->graph->edges(new Filter\Criteria\EdgeCriteria(to: $chunk, conditions: [Filter\Condition::ne('relation', $relation)])) as $edge => $props) {
        if ($this->files->revisions->counts($props)) {
          $count++;
        }
      }
    }

    return $count;
  }

}
