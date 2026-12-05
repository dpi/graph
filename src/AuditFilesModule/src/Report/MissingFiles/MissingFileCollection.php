<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Broken file links report (MissingFiles).
 *
 * Each entry is a file that content links to, and that is not there.
 *
 * @extends Reports\EntryCollection<Reports\MissingFiles\MissingFile>
 *
 * @internal
 */
final class MissingFileCollection extends Reports\EntryCollection {
}
