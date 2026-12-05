<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FilesOutsideMedia;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Files outside media report (FilesOutsideMedia).
 *
 * Each entry is a file entity that no media item is of.
 *
 * @extends Reports\EntryCollection<Reports\FilesOutsideMedia\FileOutsideMedia>
 *
 * @internal
 */
final class FileOutsideMediaCollection extends Reports\EntryCollection {
}
