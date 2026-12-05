<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Form;

use Drupal\auditfiles\AuditReport;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\graph\Entity\Graph;

/**
 * @internal
 */
final class AuditfilesSettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'auditfiles_settings';
  }

  /**
   * @phpstan-return list<string>
   */
  protected function getEditableConfigNames(): array {
    return ['auditfiles.settings'];
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $graphs = ['' => $this->t('Default graph')];
    foreach (Graph::loadMultiple() as $id => $graph) {
      $graphs[$id] = $graph->label();
    }
    $form['graph'] = [
      '#type' => 'radios',
      '#title' => $this->t('Audited graph'),
      '#description' => $this->t('The graph the reports read. The reports of file usage need a graph with the <em>File usage</em> source.'),
      '#options' => $graphs,
      '#config_target' => new ConfigTarget(
        'auditfiles.settings',
        'graph',
        fromConfig: static fn(?string $id): string => $id ?? '',
        toConfig: static fn(string $id): ?string => $id === '' ? NULL : $id,
      ),
    ];

    $form['status-report'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the reports on the status report'),
      '#description' => $this->t('Adds an entry for each <a href=":audit">file audit</a> report to the <a href=":status">status report</a>. An entry is an error when the report lists files, and shows how long counting the files took. Counting reads the graph, so the status report takes as long as the File audit page.', [
        ':audit' => Url::fromRoute('auditfiles.file_audit')->toString(),
        ':status' => Url::fromRoute('system.status')->toString(),
      ]),
      '#config_target' => 'auditfiles.settings:status-report',
    ];

    $form['reports'] = [
      '#type' => 'details',
      '#title' => $this->t('Reports'),
      '#description' => $this->t('The enabled reports. A disabled report has no page, menu link, export or entry on the status report.'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];
    foreach (AuditReport::cases() as $report) {
      $form['reports'][$report->value] = [
        '#type' => 'checkbox',
        '#title' => $report->label(),
        '#description' => $report->description(),
        // A report that is NULL in the settings shows the default. Saving the form saves the checkbox value.
        '#config_target' => new ConfigTarget(
          'auditfiles.settings',
          'reports.' . $report->value,
          fromConfig: static fn(?bool $enabled): bool => $enabled ?? $report->enabledByDefault(),
          toConfig: static fn(int|string|bool $enabled): bool => (bool) $enabled,
        ),
      ];
    }

    return parent::buildForm($form, $form_state);
  }

}
