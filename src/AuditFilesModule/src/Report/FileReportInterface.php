<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Drupal\auditfiles\Export;

/**
 * A file audit report.
 *
 * The report reads the entries from the graph, as of when the graph was last built. The entries are a collection of
 * the report entry class, for the report page and the export.
 *
 * Only the report reads the graph nodes and edges. An entry has what a page or an export shows, such as a `uri` and the
 * link to the graph page of the file.
 *
 * @template-covariant T of EntryCollection
 *
 * @internal
 */
interface FileReportInterface {

  /**
   * Checks whether the report can read what the report checks.
   *
   * For example, a usage report cannot read usage when the audited graph does not have the file usage source
   * (FileUsageGraphs). The report then has no entries.
   */
  public function available(): bool;

  /**
   * Gets the entries that the query selects, in report order.
   *
   * The graph is read when the collection is first counted or iterated. Counting the collection does not build the
   * entries.
   *
   * @return T
   *   The entries. The collection is empty when the report is not available.
   */
  public function entries(ReportQuery $query = new ReportQuery()): EntryCollection;

  /**
   * Builds the export table of the entries that the query selects (ReportExporter).
   *
   * The table has the report columns, then a row for each entry, in report order. The values are plain values, such
   * as a size in bytes rather than the formatted size of the page.
   *
   * The table reads the entries while a format writes the rows. A query without a limit, which is the default, exports
   * every entry that matches the query filter, on every page.
   *
   * @return Export\ExportTable<object>
   *   The table. The table has no rows when the report is not available.
   */
  public function export(ReportQuery $query = new ReportQuery()): Export\ExportTable;

}
