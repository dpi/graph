<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Files on disk report (DiskFiles).
 *
 * Each entry is a file on disk or in Flysystem that the filter selects.
 *
 * @extends Reports\EntryCollection<Reports\DiskFiles\DiskFile>
 *
 * @internal
 */
final class DiskFileCollection extends Reports\EntryCollection {
}
