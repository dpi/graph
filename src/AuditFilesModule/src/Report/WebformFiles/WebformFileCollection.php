<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\WebformFiles;

use Drupal\auditfiles\Report as Reports;

/**
 * The entries of the Webform files report (WebformFiles).
 *
 * Each entry is a file and the submission the file was uploaded with.
 *
 * @extends Reports\EntryCollection<Reports\WebformFiles\WebformFile>
 *
 * @internal
 */
final class WebformFileCollection extends Reports\EntryCollection {
}
