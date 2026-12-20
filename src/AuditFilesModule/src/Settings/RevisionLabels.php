<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Settings\GraphRevisions;

/**
 * The labels of the revision states in the file audit: Past, Current and Future.
 *
 * The reports count a reference as latest only when the latest revision is newer than the current revision, such as a
 * draft that is not published yet. So the file audit labels that state Future. Past and Current have the same labels
 * as on the Graph tab.
 */
final class RevisionLabels {

  /**
   * Gets the label of a state, such as Future.
   */
  public static function label(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return $state === Bridge\Revision\RevisionState::Latest ? new TranslatableMarkup('Future') : GraphRevisions::label($state);
  }

  /**
   * Gets the description of a state.
   */
  public static function description(Bridge\Revision\RevisionState $state): TranslatableMarkup {
    return $state === Bridge\Revision\RevisionState::Latest ? new TranslatableMarkup('A revision newer than the current revision, such as a draft not yet published.') : GraphRevisions::description($state);
  }

}
