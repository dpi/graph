<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Form;

use Drupal\auditfiles\Report as Reports;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Filters the entries of a report by node props.
 *
 * The form is above the report table (FileReportControllerBase). The form has a field of node props (GraphProps), with
 * suggestions from the graph facets, such as `bundle: image`.
 *
 * Filtering reloads the report page with the filter in the URL (PropsFilter). The other filters of the URL are kept.
 * The pager page is removed, so the filtered entries start at the first page. Reset reloads the page without the
 * filter.
 *
 * An entry matches a prop when the entry has any one of the values of the prop. An entry must match every prop.
 *
 * @internal
 */
final class ReportFilterForm extends FormBase {

  public function getFormId(): string {
    return 'auditfiles_report_filter';
  }

  /**
   * @phpstan-param array<string, mixed> $form
   * @phpstan-return array<string, mixed>
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $filter = $this->filter();
    $form['#attributes'] = ['class' => ['auditfiles-report-filter']];
    $form['props'] = [
      '#type' => 'graph_props',
      '#title' => $this->t('Filter by properties'),
      '#description' => $this->t('The properties of the nodes that the report lists, such as <code>bundle: image</code>. Choose a facet from the suggestions to add the pairs of the facet. A node matches a property when the node has any one of the values of the property. The report lists the nodes that match every property.'),
      '#default_value' => $filter->pairs,
      '#placeholder' => 'bundle: image',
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
    $form['#cache'] = ['contexts' => ['url.query_args:' . Reports\PropsFilter::QUERY_KEY]];

    return $form;
  }

  /**
   * @phpstan-param array<string, mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $pairs = [];
    $values = $form_state->getValue('props');
    foreach (\is_array($values) ? $values : [] as $pair) {
      $property = \is_array($pair) ? $pair['property'] ?? NULL : NULL;
      $value = \is_array($pair) ? $pair['value'] ?? NULL : NULL;
      if (\is_string($property) && \is_scalar($value)) {
        $pairs[] = ['property' => $property, 'value' => $value];
      }
    }
    $form_state->setRedirectUrl($this->page(new Reports\PropsFilter($pairs)));
  }

  /**
   * Reloads the page without the filter.
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function resetForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl($this->page(new Reports\PropsFilter()));
  }

  /**
   * Gets the URL of the current route with a filter.
   *
   * The URL keeps the current query, except the old filter and the pager page.
   */
  private function page(Reports\PropsFilter $filter): Url {
    $query = $this->getRequest()->query->all();
    unset($query[Reports\PropsFilter::QUERY_KEY], $query['page']);

    return Url::fromRouteMatch($this->getRouteMatch())->setOption('query', $query + $filter->query());
  }

  /**
   * Gets the filter of the current request.
   */
  private function filter(): Reports\PropsFilter {
    return Reports\PropsFilter::fromQuery($this->getRequest()->query->all());
  }

}
