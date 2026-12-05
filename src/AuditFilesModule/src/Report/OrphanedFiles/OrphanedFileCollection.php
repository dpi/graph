<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\OrphanedFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Orphaned files report (OrphanedFiles).
 *
 * Each entry is a file that no file entity has.
 *
 * @extends Reports\EntryCollection<Reports\OrphanedFiles\OrphanedFile>
 *
 * @internal
 */
final class OrphanedFileCollection extends Reports\EntryCollection {
}
