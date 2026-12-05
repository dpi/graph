<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MediaFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Media files report (MediaFiles).
 *
 * Each entry is a media item whose source is a file entity.
 *
 * @extends Reports\EntryCollection<Reports\MediaFiles\MediaFile>
 *
 * @internal
 */
final class MediaFileCollection extends Reports\EntryCollection {
}
