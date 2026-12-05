<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\FileEntities;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the File entities report (FileEntities).
 *
 * Each entry is a file entity.
 *
 * @extends Reports\EntryCollection<Reports\FileEntities\FileEntity>
 *
 * @internal
 */
final class FileEntityCollection extends Reports\EntryCollection {
}
