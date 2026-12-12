<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\BrokenMedia;

use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The reason that the file of a media item is not there (BrokenMedia).
 *
 * @internal
 */
enum MediaFileProblem: string {

  // The media source field references no file entity that exists. The field is empty, or the file entity was
  // deleted.
  case NoFile = 'no-file';

  // The file entity exists, and the file of the file entity is not in the site file systems.
  case NotOnDisk = 'not-on-disk';

  /**
   * Gets the problem label, as shown on the report page.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::NoFile => new TranslatableMarkup('No file entity'),
      self::NotOnDisk => new TranslatableMarkup('File not on disk'),
    };
  }

}
