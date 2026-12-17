<?php

declare(strict_types=1);

namespace Drupal\reachability\Export;

/**
 * A value in an export row with a fill colour, such as the status of a fetch.
 *
 * A format that supports colours, such as XLSX, fills the cell with the colour (ExportTable). A format without colours,
 * such as CSV, writes the value only.
 *
 * @internal
 */
final readonly class ExportFill {

  /**
   * The fill colour is six hex digits, such as `C6EFCE`.
   */
  public function __construct(
    public string|int $value,
    public string $rgb,
  ) {
  }

}
