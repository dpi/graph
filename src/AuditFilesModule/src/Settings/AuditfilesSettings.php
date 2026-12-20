<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;

/**
 * Reads the auditfiles.settings config.
 *
 * The settings are whether the status report has the reports (AuditfilesRequirements), how many entries a report page
 * lists (FileReportTable), and the revision states that the reports count (AuditedRevisions). The audited graph is not read here, because the audited graph is built into the
 * container (AuditedGraph).
 *
 * Each setting is read from the config on each use, so a change saved during the request is used.
 *
 * @internal
 */
final class AuditfilesSettings {

  /**
   * Whether the status report has an entry for each report.
   *
   * The entries are on unless the config turns the entries off.
   */
  public bool $statusReport {
  get => $this->config()->get('status-report') !== FALSE;
  }

  /**
   * The number of entries that a report page lists.
   *
   * The number is 50 when the config has no number of at least 1.
   *
   * @var positive-int
   */
  public int $itemsPerPage {
  get {
      $items = $this->config()->get('items-per-page');

      return \is_int($items) && $items > 0 ? $items : 50;
  }
  }

  /**
   * The revision states in which the reports count a reference.
   *
   * The default revision is always counted. When the setting is missing, the default and latest revisions are counted.
   */
  public Bridge\Revision\RevisionStates $revisions {
  get {
      $values = $this->config()->get('revisions');
      $states = \is_array($values) ? Bridge\Revision\RevisionStates::fromValues($values) : Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Latest);

      return $states->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Default));
  }
  }

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  private function config(): ImmutableConfig {
    return $this->configFactory->get('auditfiles.settings');
  }

}
