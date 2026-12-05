<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotReferenced;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Stale usage report (UsedNotReferenced).
 *
 * Each entry is a file entity that Drupal records usage of, and that no content references.
 *
 * @extends Reports\EntryCollection<Reports\UsedNotReferenced\UsedNotReferencedFile>
 *
 * @internal
 */
final class UsedNotReferencedFileCollection extends Reports\EntryCollection {
}
