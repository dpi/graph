<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UnusedMedia;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Unused media report (UnusedMedia).
 *
 * Each entry is a media item of a file that nothing references or embeds.
 *
 * @extends Reports\EntryCollection<Reports\UnusedMedia\UnusedMediaItem>
 *
 * @internal
 */
final class UnusedMediaItemCollection extends Reports\EntryCollection {
}
