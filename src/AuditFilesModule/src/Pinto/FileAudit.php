<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Pinto;

use Drupal\Core\Cache\RefinableCacheableDependencyInterface;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\Asset\Js;

/**
 * The File audit page (auditfiles_file_audit).
 *
 * The page has a description of the file audit and a diagram of the reports. Beside the diagram, the File audit menu
 * links are in two panels: Reports and Records.
 *
 * @internal
 */
#[Css('auditfiles-file-audit.css')]
#[Js('auditfiles-file-audit.js', attributes: ['type' => 'module'])]
final class FileAudit implements RefinableCacheableDependencyInterface {

  use DrupalInvokableSlotsTrait;

  /**
   * @param array<string, mixed> $reports
   *   The Reports panel of the File audit menu (admin_block), like a panel of links on the Configuration page. An empty
   *   array when the menu has no report link.
   * @param array<string, mixed> $records
   *   The Records panel of the File audit menu (admin_block). The panel links to the listings of every file entity,
   *   every file on disk and every media item of a file. An empty array when the menu has no listing link.
   * @param array<string, string> $urls
   *   The URLs of the enabled check pages, keyed by check, for the diagram arrows. The checks are orphaned-files,
   *   files-not-on-disk, broken-file-links, unused-files, dangling-usage, stale-usage, untracked-files, broken-media, unused-media,
   *   files-outside-media, shared-media-files and missing-media. A disabled check has no arrow.
   * @param array<string, string> $recordUrls
   *   The URLs of the enabled listing pages, keyed by record, for the record badges. Only `disk` (Files on disk),
   *   `file-entity` (File entities) and `media` (Media files) have a listing. A badge is not a link when the listing
   *   is disabled.
   * @param string $diagramUrl
   *   The URL of the diagram data (FileAuditDiagramController). The data has the state and findings of each report,
   *   and the count of each record. The diagram script fetches the data, so the page can be cached.
   * @param string $requests
   *   The parts of the diagram data in each request (DiagramRequests), as JSON. For example,
   *   `[["count:disk","orphaned-files"],["broken-file-links"]]`. The diagram script sends a request to the diagram data
   *   URL for each list of parts.
   */
  public function __construct(
    public readonly array $reports,
    public readonly array $records,
    public readonly array $urls,
    public readonly array $recordUrls,
    public readonly string $diagramUrl,
    public readonly string $requests,
  ) {
  }

}
