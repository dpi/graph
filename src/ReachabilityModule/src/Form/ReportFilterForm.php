<?php

declare(strict_types=1);

namespace Drupal\reachability\Form;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\reachability\Report as Reports;
use Drupal\reachability\Settings\ReachabilitySettings;

/**
 * Filters the URLs of a report.
 *
 * @internal
 */
final class ReportFilterForm extends FormBase {

  public function __construct(
    protected readonly Reports\UrlReport $urls,
    protected readonly ReachabilitySettings $settings,
    protected readonly Reports\UrlReportTable $table,
  ) {
  }

  public function getFormId(): string {
    return 'reachability_report_filter';
  }

  /**
   * The report, $report, lists the status codes of the status filter. Without a report, the filter offers the classes
   * of status only.
   *
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Reports\ReachabilityReport $report = NULL): array {
    $filter = $this->filter();
    $form['#attributes'] = ['class' => ['reachability-report-filter']];
    $form[Reports\UrlFilter::HOST] = [
      '#type' => 'textfield',
      '#title' => $this->t('Host'),
      // No description: a description makes the field taller than the fields and buttons beside it.
      '#placeholder' => 'youtube.com',
      '#default_value' => $filter->host,
      '#size' => 30,
    ];
    if ($report === Reports\ReachabilityReport::Media) {
      $form[Reports\UrlFilter::PROVIDER] = [
        '#type' => 'select',
        '#title' => $this->t('Provider'),
        '#options' => $this->providers($report, $filter),
        '#empty_option' => $this->t('- Any -'),
        '#empty_value' => '',
        '#default_value' => $filter->provider ?? '',
      ];
    }
    $form[Reports\UrlFilter::SEARCH] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL contains'),
      '#default_value' => $filter->search,
      '#size' => 30,
    ];
    $form[Reports\UrlFilter::STATUS] = [
      '#type' => 'select',
      '#title' => $this->t('Status'),
      '#options' => $this->statuses($report, $filter),
      '#empty_option' => $this->t('- Any -'),
      '#empty_value' => '',
      '#default_value' => $filter->query()[Reports\UrlFilter::STATUS] ?? '',
    ];
    // Only a link fetch records redirects, so only the Links report has the filter.
    if ($report === Reports\ReachabilityReport::Links) {
      $form[Reports\UrlFilter::REDIRECTED] = [
        '#type' => 'select',
        '#title' => $this->t('Redirected'),
        '#options' => [
          'yes' => $this->t('Yes'),
          'no' => $this->t('No'),
        ],
        '#empty_option' => $this->t('- Any -'),
        '#empty_value' => '',
        '#default_value' => $filter->query()[Reports\UrlFilter::REDIRECTED] ?? '',
      ];
    }
    // The options are the recorded states that one or more URLs of the report have. So Future is not an option when
    // no URL is future. Any lists every URL of the report, because the table only has URLs in the recorded states.
    $states = $report === NULL ? $this->settings->revisions() : $this->table->revisionStates($report);
    if ($filter->revision !== NULL) {
      $states = $states->with(Bridge\Revision\RevisionStates::of($filter->revision));
    }
    if (\count($states) > 1 || $filter->revision !== NULL) {
      $revisions = [];
      foreach ($states as $state) {
        $revisions[$state->value] = GraphRevisions::label($state);
      }
      $form[Reports\UrlFilter::REVISION] = [
        '#type' => 'select',
        '#title' => $this->t('Revision'),
        '#options' => $revisions,
        '#empty_option' => $this->t('- Any -'),
        '#empty_value' => '',
        '#default_value' => $filter->query()[Reports\UrlFilter::REVISION] ?? '',
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['filter'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filter'),
      '#button_type' => 'primary',
    ];
    if (!$filter->isEmpty()) {
      $form['actions']['reset'] = [
        '#type' => 'submit',
        '#value' => $this->t('Reset'),
        '#submit' => ['::resetForm'],
        '#limit_validation_errors' => [],
      ];
    }
    // The filter is in the URL query.
    $form['#cache'] = [
      'contexts' => \array_map(static fn(string $key): string => 'url.query_args:' . $key, Reports\UrlFilter::KEYS),
      // A fetch adds status codes without invalidating a cache tag.
      'max-age' => 0,
    ];

    return $form;
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $host = $form_state->getValue(Reports\UrlFilter::HOST);
    $search = $form_state->getValue(Reports\UrlFilter::SEARCH);
    $status = $form_state->getValue(Reports\UrlFilter::STATUS);
    $provider = $form_state->getValue(Reports\UrlFilter::PROVIDER);
    $revision = $form_state->getValue(Reports\UrlFilter::REVISION);
    $redirected = $form_state->getValue(Reports\UrlFilter::REDIRECTED);
    $form_state->setRedirectUrl($this->page(new Reports\UrlFilter(
      host: \is_string($host) ? $host : NULL,
      search: \is_string($search) ? $search : NULL,
      status: \is_scalar($status) ? (string) $status : NULL,
      provider: \is_string($provider) ? $provider : NULL,
      revision: \is_string($revision) ? $revision : NULL,
      redirected: \is_string($redirected) ? $redirected : NULL,
    )));
  }

  /**
   * Reloads the page without the filter.
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function resetForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl($this->page(new Reports\UrlFilter()));
  }

  /**
   * Gets the URL of the current route with a filter.
   *
   * The URL keeps the current query, except the old filter and the pager page.
   */
  private function page(Reports\UrlFilter $filter): Url {
    $query = $this->getRequest()->query->all();
    foreach ([...Reports\UrlFilter::KEYS, 'page'] as $key) {
      unset($query[$key]);
    }

    return Url::fromRouteMatch($this->getRouteMatch())->setOption('query', $query + $filter->query());
  }

  /**
   * Builds the options of the status filter: each class of status, then each status code of the report.
   *
   * The status code of the filter is offered too, so the filter shows the status code after the URLs of the status
   * code change.
   *
   * @return array<string, mixed>
   *   The options, keyed by URL query value. The status codes are an option group.
   */
  private function statuses(?Reports\ReachabilityReport $report, Reports\UrlFilter $filter): array {
    $options = [];
    foreach (Reports\FetchStatus::cases() as $class) {
      $options[$class->value] = $class->label();
    }
    $codes = $report === NULL ? [] : $this->urls->statuses($report);
    if (\is_int($filter->status)) {
      $codes[] = $filter->status;
    }
    $codes = \array_values(\array_unique($codes));
    \sort($codes);
    if ($codes !== []) {
      $labels = \array_map(\strval(...), $codes);
      $options[(string) $this->t('Status code')] = \array_combine($labels, $labels);
    }

    return $options;
  }

  /**
   * Builds the options of the provider filter: each provider of the report.
   *
   * The provider of the filter is offered too, so the filter shows the provider after the URLs of the provider change.
   *
   * @return array<string, string>
   *   The options, keyed by URL query value.
   */
  private function providers(Reports\ReachabilityReport $report, Reports\UrlFilter $filter): array {
    $providers = $this->urls->providers($report);
    if ($filter->provider !== NULL) {
      $providers[] = $filter->provider;
    }
    $providers = $providers |> \array_unique(...) |> \array_values(...);
    \sort($providers);

    return \array_combine($providers, $providers);
  }

  /**
   * Gets the filter of the current request.
   */
  private function filter(): Reports\UrlFilter {
    return Reports\UrlFilter::fromQuery($this->getRequest()->query->all());
  }

}
