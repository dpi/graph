<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\MissingMedia;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Missing media report (MissingMedia).
 *
 * Each entry is a reference or embed of a media item that does not exist.
 *
 * @extends Reports\EntryCollection<\Drupal\graph\Report\BrokenReference>
 *
 * @internal
 */
final class MissingMediaCollection extends Reports\EntryCollection {
}
