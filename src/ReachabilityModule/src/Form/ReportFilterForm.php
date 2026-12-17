<?php

declare(strict_types=1);

namespace Drupal\reachability\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\reachability\Report as Reports;

/**
 * Filters the URLs of a report by host, text, and the status of the last fetch.
 *
 * The status filter offers each class of status (FetchStatus), then each HTTP status code the URLs of the report have.
 *
 * @internal
 */
final class ReportFilterForm extends FormBase {

  public function __construct(
    protected readonly Reports\UrlReport $urls,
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
      // No description: a description makes the field taller than the fields and buttons beside it. A leading `www.`
      // is ignored, so the placeholder has none.
      '#placeholder' => 'youtube.com',
      '#default_value' => $filter->host,
      '#size' => 30,
    ];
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
      'contexts' => ['url.query_args:' . Reports\UrlFilter::HOST, 'url.query_args:' . Reports\UrlFilter::SEARCH, 'url.query_args:' . Reports\UrlFilter::STATUS],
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
    $form_state->setRedirectUrl($this->page(new Reports\UrlFilter(
      host: \is_string($host) ? $host : NULL,
      search: \is_string($search) ? $search : NULL,
      status: \is_scalar($status) ? (string) $status : NULL,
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
    unset($query[Reports\UrlFilter::HOST], $query[Reports\UrlFilter::SEARCH], $query[Reports\UrlFilter::STATUS], $query['page']);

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
   * Gets the filter of the current request.
   */
  private function filter(): Reports\UrlFilter {
    return Reports\UrlFilter::fromQuery($this->getRequest()->query->all());
  }

}
