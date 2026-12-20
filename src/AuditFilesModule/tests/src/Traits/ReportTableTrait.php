<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Traits;

use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\Core\Link;
use function Safe\preg_replace;

/**
 * Builds report tables in a kernel test, and reads the table cells as text.
 */
trait ReportTableTrait {

  /**
   * Gets the table and cells service of the reports.
   */
  protected function reportTable(): Reports\FileReportTable {
    return new Reports\FileReportTable($this->container->get('pager.manager'), $this->container->get(AuditfilesSettings::class));
  }

  /**
   * Gets the counted revision states, as the settings of the test choose the states.
   */
  protected function auditedRevisions(): AuditedRevisions {
    return new AuditedRevisions($this->container->get(AuditfilesSettings::class));
  }

  /**
   * Gets the text of the columns of each table row.
   *
   * Each cell is text, a link or a render array. Runs of white space in the
   * text become one space.
   *
   * @param array<string, mixed> $table
   *   The table.
   * @param list<int>|null $columns
   *   The columns. NULL for every column.
   *
   * @return list<list<string>>
   *   The text of the columns, for each row.
   */
  protected function rows(array $table, ?array $columns = NULL): array {
    self::assertIsArray($table['#rows'] ?? NULL);
    $renderer = $this->container->get('renderer');
    $rows = [];
    foreach ($table['#rows'] as $row) {
      self::assertIsArray($row);
      $texts = [];
      foreach ($columns ?? \array_keys($row) as $column) {
        $cell = $row[$column] ?? '';
        if (\is_array($cell)) {
          $content = \is_array($cell['data'] ?? NULL) ? $cell['data'] : $cell;
          $html = (string) $renderer->renderInIsolation($content);
        }
        else {
          $html = match (TRUE) {
            $cell instanceof Link => (string) $cell->toString(),
            \is_scalar($cell) || $cell instanceof \Stringable => (string) $cell,
            default => self::fail('A cell of text, a link, or a render array'),
          };
        }
        $texts[] = \trim(preg_replace('/\s+/', ' ', \strip_tags($html)));
      }
      $rows[] = $texts;
    }

    return $rows;
  }

}
