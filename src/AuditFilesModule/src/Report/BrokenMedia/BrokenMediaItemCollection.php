<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\BrokenMedia;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Broken media report (BrokenMedia).
 *
 * Each entry is a media item whose file is not there.
 *
 * @extends Reports\EntryCollection<Reports\BrokenMedia\BrokenMediaItem>
 *
 * @internal
 */
final class BrokenMediaItemCollection extends Reports\EntryCollection {
}
