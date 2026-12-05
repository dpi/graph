<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ReferencedNotUsed;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Untracked files report (ReferencedNotUsed).
 *
 * Each entry is a file entity that content references, and that Drupal records no usage of.
 *
 * @extends Reports\EntryCollection<Reports\ReferencedNotUsed\ReferencedNotUsedFile>
 *
 * @internal
 */
final class ReferencedNotUsedFileCollection extends Reports\EntryCollection {
}
