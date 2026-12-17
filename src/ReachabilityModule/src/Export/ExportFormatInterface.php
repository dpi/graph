<?php

declare(strict_types=1);

namespace Drupal\reachability\Export;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * A report export format, such as CSV.
 *
 * A format writes the report table (ExportTable) to a stream (ReportExporter).
 *
 * A format is a service tagged ReportExporter::FORMAT_TAG. ReachabilityServiceProvider defines the service only when the
 * format library is installed.
 *
 * @internal
 */
interface ExportFormatInterface {

  /**
   * Gets the format id, as used in the export URL, such as `csv`.
   */
  public function id(): string;

  /**
   * Gets the format name, such as "CSV".
   */
  public function label(): TranslatableMarkup;

  /**
   * Gets the media type of the exported file, such as `text/csv`.
   */
  public function mimeType(): string;

  /**
   * Gets the extension of the exported file, without a dot, such as `csv`.
   */
  public function extension(): string;

  /**
   * Writes a table to a stream, the header first, then every row.
   *
   * $stream is a writable stream, such as php://output.
   *
   * @phpstan-param ExportTable<object> $table
   * @phpstan-param resource $stream
   */
  public function write(ExportTable $table, $stream): void;

}
