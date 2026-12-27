<?php

declare(strict_types=1);

namespace Drupal\reachability\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\ConfigTarget;
use Drupal\Core\Form\FormStateInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\reachability\Report\ReachabilityReport;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Settings\ReachabilityTabStatus;
use Drupal\reachability\Ui\ReachabilityUiPass;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The reachability settings.
 *
 * @internal
 */
final class ReachabilitySettingsForm extends ConfigFormBase {

  /**
   * The intervals offered, in seconds.
   */
  private const INTERVALS = [0, 3600, 21600, 43200, 86400, 604800];

  /**
   * The maximum ages of a fetch offered, in seconds: 0 for no maximum, then 7, 30, 90, 180 and 365 days.
   */
  private const MAX_AGES = [0, 604800, 2592000, 7776000, 15552000, 31536000];

  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    protected readonly DateFormatterInterface $dateFormatter,
    protected readonly ReachabilitySettings $settings,
    #[Autowire(param: ReachabilityUiPass::SET_BY_PARAMETER)]
    protected readonly bool $uiSetByParameter = FALSE,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  public function getFormId(): string {
    return 'reachability_settings';
  }

  /**
   * @phpstan-return list<string>
   */
  protected function getEditableConfigNames(): array {
    return ['reachability.settings'];
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['ui'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable the UI'),
      '#description' => $this->uiSetByParameter
        ? $this->t('Disabled by the <code>reachability.ui</code> container parameter, which overrides this setting.')
        : $this->t('Disables the reports, exports, and tabs. When disabled, URLs are still synced and fetched, and this settings page and the commands are still available.'),
      '#disabled' => $this->uiSetByParameter,
    ];
    // A container parameter overrides the setting, so the disabled field saves nothing.
    if ($this->uiSetByParameter) {
      $form['ui']['#default_value'] = $this->settings->uiEnabled();
    }
    else {
      $form['ui']['#config_target'] = new ConfigTarget(
        'reachability.settings',
        'ui',
        fromConfig: static fn(?bool $enabled): bool => $enabled ?? TRUE,
        toConfig: static fn(int|string|bool $enabled): bool => (bool) $enabled,
      );
    }

    $graphs = ['' => $this->t('Default graph')];
    foreach (Graph::loadMultiple() as $id => $graph) {
      $graphs[$id] = $graph->label();
    }
    $form['graph'] = [
      '#type' => 'radios',
      '#title' => $this->t('Checked graph'),
      '#description' => $this->t('The graph the URLs of other sites are read from.'),
      '#options' => $graphs,
      '#config_target' => new ConfigTarget(
        'reachability.settings',
        'graph',
        fromConfig: static fn(?string $id): string => $id ?? '',
        toConfig: static fn(string $id): ?string => $id === '' ? NULL : $id,
      ),
    ];

    $form['revisions'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Revisions'),
      '#description' => $this->t('The revisions whose URLs are recorded, and fetched. A URL the site uses only in other revisions is not tracked. The checked graph records the revisions set for that graph on the Graph entities page. The next sync applies a change.'),
      '#options' => [],
      '#attributes' => ['class' => ['reachability-revisions']],
      '#wrapper_attributes' => ['class' => ['reachability-revisions']],
      '#attached' => ['library' => ['reachability/settings']],
      '#config_target' => new ConfigTarget(
        'reachability.settings',
        'revisions',
        fromConfig: fn(mixed $values): array => $this->settings->revisions()->values(),
        toConfig: static fn(array $checked): array => (\array_filter($checked) |> Bridge\Revision\RevisionStates::fromValues(...))
          ->with(Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current))
          ->values(),
      ),
    ];
    foreach (Bridge\Revision\RevisionState::cases() as $state) {
      $form['revisions']['#options'][$state->value] = GraphRevisions::label($state);
      $form['revisions'][$state->value] = [
        '#description' => GraphRevisions::description($state),
        // Current is always recorded.
        '#disabled' => $state === Bridge\Revision\RevisionState::Current,
      ];
    }

    $form['sync-interval'] = [
      '#type' => 'select',
      '#title' => $this->t('Sync the URLs'),
      '#description' => $this->t('How often the schedule syncs every URL with the graph. The schedule runs while a worker consumes the schedule.'),
      '#options' => $this->intervals('sync-interval', self::INTERVALS),
      '#config_target' => self::numberTarget('sync-interval'),
    ];

    $form['sync-after-seed'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Sync the URLs after a seed'),
      '#description' => $this->t('Requests a sync of every URL after the graph is seeded. The schedule runs the sync within a minute, while a worker consumes the schedule.'),
      '#config_target' => self::booleanTarget('sync-after-seed'),
    ];

    $form['sync-after-changes'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Sync the URLs of changed content'),
      '#description' => $this->t('Syncs the URLs of content when the content is created, changed or deleted. Applies when the graph is kept up to date as content is saved.'),
      '#config_target' => self::booleanTarget('sync-after-changes'),
    ];

    $form['fetches'] = [
      '#type' => 'details',
      '#title' => $this->t('Fetches'),
      '#description' => $this->t('Each URL is fetched to check whether the URL is reachable.'),
      '#open' => TRUE,
    ];
    $form['fetches']['fetch-interval'] = [
      '#type' => 'select',
      '#title' => $this->t('Fetch each URL'),
      '#description' => $this->t('How often each URL is fetched.'),
      '#options' => $this->intervals('fetch-interval', self::INTERVALS),
      '#config_target' => self::numberTarget('fetch-interval'),
    ];
    $form['fetches']['host-interval'] = [
      '#type' => 'number',
      '#title' => $this->t('Time between fetches from one host'),
      '#description' => $this->t('The fetches of one host, such as youtube.com, are at least this many seconds apart.'),
      '#min' => 1,
      '#field_suffix' => $this->t('seconds'),
      '#config_target' => self::numberTarget('host-interval'),
    ];
    $form['fetches']['fetch-concurrency'] = [
      '#type' => 'number',
      '#title' => $this->t('Fetches at once'),
      '#description' => $this->t('The most URLs fetched at once, from different hosts.'),
      '#min' => 1,
      '#config_target' => self::numberTarget('fetch-concurrency'),
    ];
    $form['fetches']['fetch-keep'] = [
      '#type' => 'number',
      '#title' => $this->t('Fetches kept of each URL'),
      '#description' => $this->t('Maximum number of fetch data are kept.'),
      '#min' => 0,
      '#config_target' => self::numberTarget('fetch-keep'),
    ];
    $form['fetches']['fetch-max-age'] = [
      '#type' => 'select',
      '#title' => $this->t('Keep a fetch for'),
      '#description' => $this->t('Older fetches are removed.'),
      '#options' => $this->intervals('fetch-max-age', self::MAX_AGES, recurring: FALSE),
      '#config_target' => self::numberTarget('fetch-max-age'),
    ];

    $form['run-command'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable the run command'),
      '#description' => $this->t('Adds <code>dr reachability:run</code>, which handles what is due now, then stops. For a cron job, on hosting platforms not compatible with long-lived commands.'),
      '#config_target' => new ConfigTarget(
        'reachability.settings',
        'run-command',
        toConfig: static fn(int|string|bool $enabled): bool => (bool) $enabled,
      ),
    ];

    $form['reports'] = [
      '#type' => 'details',
      '#title' => $this->t('Reports'),
      '#description' => $this->t('The enabled reports. A disabled report has no page, menu link or export.'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];
    foreach (ReachabilityReport::cases() as $report) {
      $form['reports'][$report->value] = [
        '#type' => 'checkbox',
        '#title' => $report->label(),
        '#description' => $report->description(),
        // A report that is NULL in the settings shows the default. Saving the form saves the checkbox value.
        '#config_target' => new ConfigTarget(
          'reachability.settings',
          'reports.' . $report->value,
          fromConfig: static fn(?bool $enabled): bool => $enabled ?? $report->enabledByDefault(),
          toConfig: static fn(int|string|bool $enabled): bool => (bool) $enabled,
        ),
      ];
    }

    $form['tab-status'] = [
      '#type' => 'radios',
      '#title' => $this->t('Status in the Reachability tab'),
      '#description' => $this->t('How the label of the Reachability tab of a media item or a graph node shows the status of the last fetch of the URL.'),
      '#options' => [
        ReachabilityTabStatus::Icon->value => $this->t('Icon'),
        ReachabilityTabStatus::Text->value => $this->t('Text'),
        ReachabilityTabStatus::Off->value => $this->t('Off'),
      ],
      '#config_target' => 'reachability.settings:tab-status',
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * Builds the options of an interval setting, with the interval in the config when the interval is not offered.
   *
   * $offered are the intervals offered, in seconds. A recurring interval is labelled "Every 1 day" and 0 "Never". A
   * period, such as the maximum age of a fetch, is labelled "1 day" and 0 "Forever".
   *
   * @phpstan-param list<int<0, max>> $offered
   * @phpstan-return array<int, \Drupal\Core\StringTranslation\TranslatableMarkup|string>
   */
  private function intervals(string $key, array $offered, bool $recurring = TRUE): array {
    $current = $this->config('reachability.settings')->get($key);
    $options = [];
    foreach (\array_unique([...$offered, ...(\is_int($current) && $current >= 0 ? [$current] : [])]) as $seconds) {
      $options[$seconds] = match (TRUE) {
        $seconds === 0 => $recurring ? $this->t('Never') : $this->t('Forever'),
        $recurring => $this->t('Every @interval', ['@interval' => $this->dateFormatter->formatInterval($seconds)]),
        default => $this->dateFormatter->formatInterval($seconds),
      };
    }
    \ksort($options);

    return $options;
  }

  /**
   * Builds the config target of a setting that is a whole number, such as an interval in seconds.
   */
  private static function numberTarget(string $key): ConfigTarget {
    return new ConfigTarget(
      'reachability.settings',
      $key,
      fromConfig: static fn(mixed $value): int => \is_int($value) ? $value : 0,
      toConfig: static fn(int|string $value): int => (int) $value,
    );
  }

  /**
   * Builds the config target of a setting that is enabled when the setting is missing.
   */
  private static function booleanTarget(string $key): ConfigTarget {
    return new ConfigTarget(
      'reachability.settings',
      $key,
      fromConfig: static fn(?bool $enabled): bool => $enabled ?? TRUE,
      toConfig: static fn(int|string|bool $enabled): bool => (bool) $enabled,
    );
  }

}
