<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Export;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use function Safe\fclose;
use function Safe\fopen;

/**
 * Exports a report table as a download.
 *
 * The export is in any format that the site has (ExportFormatInterface). AuditfilesServiceProvider defines the
 * exporter, the formats and the export routes (ExportRoutes) only when the library of a format is installed, such as
 * league/csv for CSV. Without a format, the reports have no export.
 *
 * @internal
 */
final readonly class ReportExporter {

  /**
   * The service tag of an export format.
   */
  public const FORMAT_TAG = 'auditfiles.export_format';

  /**
   * The formats, keyed by id.
   *
   * @var array<string, ExportFormatInterface>
   */
  private array $formats;

  /**
   * @param iterable<ExportFormatInterface> $formats
   *   The formats, from the services tagged FORMAT_TAG.
   */
  public function __construct(iterable $formats) {
    $byId = [];
    foreach ($formats as $format) {
      $byId[$format->id()] = $format;
    }
    $this->formats = $byId;
  }

  /**
   * Gets the formats.
   *
   * @return array<string, ExportFormatInterface>
   *   The formats, keyed by id.
   */
  public function formats(): array {
    return $this->formats;
  }

  /**
   * Gets a format by id, or NULL when the site does not have the format.
   */
  public function format(string $id): ?ExportFormatInterface {
    return $this->formats[$id] ?? NULL;
  }

  /**
   * Builds the download of a table in a format.
   *
   * The table is written while the response is sent. The response is never cached.
   *
   * @param ExportTable<object> $table
   *   The table.
   * @param ExportFormatInterface $format
   *   The format.
   * @param string $name
   *   The file name, without the extension.
   */
  public function response(ExportTable $table, ExportFormatInterface $format, string $name): StreamedResponse {
    $response = new StreamedResponse(static function () use ($table, $format): void {
      $stream = fopen('php://output', 'wb');
      $format->write($table, $stream);
      fclose($stream);
    });
    $response->headers->set('Content-Type', $format->mimeType());
    $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name . '.' . $format->extension()));
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');

    return $response;
  }

}
