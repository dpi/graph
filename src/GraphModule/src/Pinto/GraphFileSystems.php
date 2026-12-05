<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;

/**
 * Shows the File systems page (graph_file_systems).
 *
 * The page has a table of the file systems the graph has files from, one per scheme. Each row shows the file system
 * type, and the patterns of the file system filter, grouped by what each pattern does.
 *
 * @phpstan-type FileSystemRow array{scheme: string, type: string|\Stringable, only: list<string>, paths: list<string>, globs: list<string>}
 *
 * @internal
 */
#[Css('graph-file-systems.css')]
final class GraphFileSystems {

  use DrupalInvokableSlotsTrait;

  /**
   * @param list<FileSystemRow> $fileSystems
   *   Each file system: the scheme, the type as text for people, and the filter patterns. The patterns are the
   *   includes (only), the skipped paths (paths), and the skipped patterns with a wildcard (globs).
   * @param string $features
   *   The URL of the Features page, where the features that find file systems are enabled.
   */
  public function __construct(
    public readonly array $fileSystems,
    public readonly string $features,
  ) {
  }

}
