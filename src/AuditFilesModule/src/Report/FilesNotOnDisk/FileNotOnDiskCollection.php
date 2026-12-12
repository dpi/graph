<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesNotOnDisk;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Files not on disk report (FilesNotOnDisk).
 *
 * Each entry is a file entity whose file is not in the site file systems.
 *
 * @extends Reports\EntryCollection<Reports\FilesNotOnDisk\FileNotOnDisk>
 *
 * @internal
 */
final class FileNotOnDiskCollection extends Reports\EntryCollection {
}
