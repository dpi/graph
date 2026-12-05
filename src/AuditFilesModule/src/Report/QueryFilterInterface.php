<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

/**
 * A report filter that is read from the URL query of a page.
 *
 * A controller method gets the filter of the request from a parameter of the filter class
 * (QueryFilterValueResolver). For example, `Reports\PropsFilter $propsFilter = new Reports\PropsFilter()`.
 *
 * @internal
 */
interface QueryFilterInterface {

  /**
   * Reads the filter from the URL query of a page.
   *
   * An invalid value is skipped.
   *
   * @param array<mixed> $query
   *   The query.
   */
  public static function fromQuery(array $query): static;

}
