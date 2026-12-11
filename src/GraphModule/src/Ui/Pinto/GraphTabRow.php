<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

/**
 * A section of the Graph tab, as rendered.
 *
 * @internal
 */
final readonly class GraphTabRow {

  /**
   * @param list<list<array<string, mixed>>> $columns
   *   The columns, each a list of render arrays.
   * @param bool $intro
   *   Whether the introduction goes before the row.
   */
  private function __construct(
    public array $columns,
    public bool $intro,
  ) {
  }

  /**
   * Creates a row.
   *
   * @param list<list<array<string, mixed>>> $columns
   *   The columns, each a list of render arrays.
   * @param bool $intro
   *   Whether the introduction goes before the row.
   */
  public static function create(array $columns, bool $intro): self {
    return new self(
      columns: $columns,
      intro: $intro,
    );
  }

}
