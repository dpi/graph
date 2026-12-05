<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\ManagedNotUsed;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Unused files report (ManagedNotUsed).
 *
 * Each entry is a file entity that Drupal records no usage of.
 *
 * @extends Reports\EntryCollection<Reports\ManagedNotUsed\ManagedNotUsedFile>
 *
 * @internal
 */
final class ManagedNotUsedFileCollection extends Reports\EntryCollection {
}
