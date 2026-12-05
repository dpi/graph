<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\SharedMediaFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Shared media files report (SharedMediaFiles).
 *
 * Each entry is a file entity that two or more media items are of.
 *
 * @extends Reports\EntryCollection<Reports\SharedMediaFiles\SharedMediaFile>
 *
 * @internal
 */
final class SharedMediaFileCollection extends Reports\EntryCollection {
}
