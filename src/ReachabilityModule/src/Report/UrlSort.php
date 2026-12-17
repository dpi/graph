<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

/**
 * The order of the URLs of a report page: a column, ascending or descending.
 *
 * The column is a key of FIELDS, such as `status`. A URL never fetched sorts as the lowest status and the oldest fetch.
 * URLs with the same value are in URL order.
 *
 * @internal
 */
final readonly class UrlSort {

  /**
   * The columns a page sorts by.
   */
  public const FIELDS = [
    'url',
    'status',
    'host',
    'provider',
    'fetched',
  ];

  /**
   * The column, a value of FIELDS.
   */
  public string $field;

  /**
   * A $field that is not a value of FIELDS sorts by URL.
   */
  public function __construct(
    string $field = 'url',
    public \SortDirection $direction = \SortDirection::Ascending,
  ) {
    $this->field = \in_array($field, self::FIELDS, TRUE) ? $field : 'url';
  }

}
