<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Settings;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;

/**
 * Reads the auditfiles.settings config.
 *
 * The settings are whether the status report has the reports (AuditfilesRequirements), and how many entries a report
 * page lists (FileReportTable). The audited graph is not read here, because the audited graph is built into the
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

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  private function config(): ImmutableConfig {
    return $this->configFactory->get('auditfiles.settings');
  }

}
