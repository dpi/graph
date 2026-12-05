<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UsedNotManaged;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Dangling usage report (UsedNotManaged).
 *
 * Each entry is a file id that Drupal records usage of, and that no file entity has.
 *
 * @extends Reports\EntryCollection<Reports\UsedNotManaged\UsedNotManagedFile>
 *
 * @internal
 */
final class UsedNotManagedFileCollection extends Reports\EntryCollection {
}
