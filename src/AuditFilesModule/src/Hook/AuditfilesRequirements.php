<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Hook;

use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\ReportState;
use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\Stopwatch\Stopwatch;

/**
 * Adds a status report entry for each enabled check.
 *
 * @internal
 */
final class AuditfilesRequirements {

  use StringTranslationTrait;

  public function __construct(
    private readonly AuditfilesSettings $settings,
    private readonly Reports\FileReports $reports,
    private readonly EnabledReports $enabledReports,
  ) {
  }

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   An entry for each enabled check, or an empty array when the settings turn the entries off.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    if (!$this->settings->statusReport) {
      return [];
    }

    $counts = $this->reports->counts();
    $requirements = [];
    foreach ($this->enabledReports->checks() as $check) {
      $event = (new Stopwatch(TRUE))->start($check->value);
      [$state, $entries] = $this->reports->state($check, $counts[$check->record()]);
      $ms = \number_format($event->stop()->getDuration(), 2);
      $link = ['@url' => Url::fromRoute($check->route())->toString()];

      $requirements[\str_replace('.', '_', $check->route())] = [
        'title' => $this->t('File audit: @report', ['@report' => $check->label()]),
      ] + match ($state) {
        ReportState::Empty => [
          'value' => $this->t('Nothing to check, @ms ms', ['@ms' => $ms]),
          'description' => $this->t('The <a href="@url">report</a> had nothing to check. The record that the report checks is empty, the report needs a source that the audited graph does not have, or the graph cannot be read.', $link),
          'severity' => RequirementSeverity::Warning,
        ],
        ReportState::Failing, ReportState::Ok => [
          'value' => $this->formatPlural($entries, '1 failure, @ms ms', '@count failures, @ms ms', ['@ms' => $ms]),
          'description' => $this->t('<a href="@url">See the report</a>.', $link),
          'severity' => $state === ReportState::Failing ? RequirementSeverity::Error : RequirementSeverity::OK,
        ],
      };
    }

    return $requirements;
  }

}
